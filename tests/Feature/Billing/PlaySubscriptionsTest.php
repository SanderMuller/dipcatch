<?php declare(strict_types=1);

use App\Actions\Billing\SyncPlaySubscription;
use App\Billing\GooglePlay\PlayDeveloperApi;
use App\Billing\GooglePlay\PlayPurchase;
use App\Billing\GooglePlay\PlayRefusal;
use App\Jobs\HandlePlayPurchase;
use App\Models\PlaySubscription;
use App\Models\User;
use App\Services\Google\GoogleApiFailed;
use App\Services\Google\GoogleIdTokens;
use Firebase\JWT\JWT;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/** Google Play subscriptions after the purchase: state, notifications and the hourly check. */
beforeEach(function (): void {
    Cache::flush();
    Http::preventStrayRequests();
    configurePlayBilling();
    Config::set('android.play_billing.rtdn_audience', 'https://dipcatch.example/webhooks/google-play');
    Config::set('android.play_billing.rtdn_service_account', 'pubsub@dipcatch-test.iam.gserviceaccount.com');
});

/** Google's public keys, as its key set lists them. */
function fakeGoogleKeys(): void
{
    $details = openssl_pkey_get_details(openssl_pkey_get_public(googleKeyPair()['public']) ?: throw new RuntimeException('No key.'));
    $rsa = is_array($details) && is_array($details['rsa'] ?? null) ? $details['rsa'] : [];
    $number = static fn (mixed $value): string => rtrim(strtr(base64_encode(is_string($value) ? $value : ''), '+/', '-_'), '=');

    Http::fake([GoogleIdTokens::KEYS_URL => Http::response(['keys' => [
        ['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => 'key-1', 'n' => $number($rsa['n'] ?? null), 'e' => $number($rsa['e'] ?? null)],
    ]])]);
}

/**
 * @param  array<string, mixed>  $claims
 */
function pubSubToken(array $claims = [], ?string $privateKey = null): string
{
    return JWT::encode([
        'iss' => 'https://accounts.google.com',
        'aud' => 'https://dipcatch.example/webhooks/google-play',
        'email' => 'pubsub@dipcatch-test.iam.gserviceaccount.com',
        'email_verified' => true,
        'iat' => now()->subMinute()->getTimestamp(),
        'exp' => now()->addHour()->getTimestamp(),
        ...$claims,
    ], $privateKey ?? googleKeyPair()['private'], 'RS256', 'key-1');
}

/**
 * @param  array<string, mixed>  $notification
 * @return TestResponse<Response>
 */
function notifyPlay(array $notification, ?string $token = null): TestResponse
{
    return test()->withToken($token ?? pubSubToken())->postJson('/webhooks/google-play', [
        'message' => ['data' => base64_encode(json_encode(['version' => '1.0', 'packageName' => 'eu.dipcatch.app', 'eventTimeMillis' => '1', ...$notification], JSON_THROW_ON_ERROR)), 'messageId' => '1'],
        'subscription' => 'projects/dipcatch-test/subscriptions/play',
    ]);
}

function runPlayJob(string $token): void
{
    dispatch_sync(new HandlePlayPurchase($token));
}

test('which states give Pro, and which can still charge', function (Closure $make, bool $entitled, bool $live): void {
    $subscription = $make();
    assert($subscription instanceof PlaySubscription);

    expect($subscription->isEntitled())->toBe($entitled)
        ->and(PlaySubscription::query()->entitled()->exists())->toBe($entitled)
        ->and($subscription->isLive())->toBe($live)
        ->and(PlaySubscription::query()->live()->exists())->toBe($live);
})->with([
    'active' => [fn () => PlaySubscription::factory()->active()->create(), true, true],
    'canceled, still paid' => [fn () => PlaySubscription::factory()->canceled()->create(), true, true],
    'canceled, past its end' => [fn () => PlaySubscription::factory()->canceled()->create(['expires_at' => now()->subMinute()]), false, false],
    'in the grace period' => [fn () => PlaySubscription::factory()->inGracePeriod()->create(), true, true],
    'a renewal not heard of yet' => [fn () => PlaySubscription::factory()->active()->create(['expires_at' => now()->subMinutes(119)]), true, true],
    'a renewal that never came' => [fn () => PlaySubscription::factory()->active()->create(['expires_at' => now()->subMinutes(121)]), false, false],
    'on hold' => [fn () => PlaySubscription::factory()->onHold()->create(), false, true],
    'paused' => [fn () => PlaySubscription::factory()->onHold()->create(['state' => PlaySubscription::STATE_PAUSED]), false, true],
    'replaced' => [fn () => PlaySubscription::factory()->canceled()->create(['replaced_at' => now()]), false, false],
    'replaced, on hold' => [fn () => PlaySubscription::factory()->onHold()->create(['replaced_at' => now()]), false, false],
    'expired' => [fn () => PlaySubscription::factory()->expired()->create(), false, false],
    'pending' => [fn () => PlaySubscription::factory()->pending()->create(), false, false],
    'refused' => [fn () => PlaySubscription::factory()->refused()->create(), false, false],
    'refused and on hold' => [fn () => PlaySubscription::factory()->onHold()->refused()->create(), false, false],
    'not acknowledged yet' => [fn () => PlaySubscription::factory()->unacknowledged()->create(), true, true],
    'a state from later' => [fn () => PlaySubscription::factory()->create(['state' => 'SUBSCRIPTION_STATE_NEW']), false, false],
]);

test('Google\'s answer is read field by field, and unknown or missing ones do no harm', function (): void {
    $full = PlayPurchase::fromGoogle([
        'subscriptionState' => 'SUBSCRIPTION_STATE_ACTIVE',
        'lineItems' => [['productId' => 'pro', 'expiryTime' => '2027-01-26T10:15:00.123456789Z', 'offerDetails' => ['basePlanId' => 'yearly'], 'autoRenewingPlan' => ['autoRenewEnabled' => true]]],
        'linkedPurchaseToken' => 'earlier',
        'acknowledgementState' => 'ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED',
        'externalAccountIdentifiers' => ['obfuscatedExternalAccountId' => 'mine'],
        'outOfAppPurchaseContext' => ['expiredPurchaseToken' => 'expired', 'expiredExternalAccountIdentifiers' => ['obfuscatedExternalAccountId' => 'was-mine']],
        'somethingNew' => ['x' => 1],
    ]);

    expect($full->expiresAt?->toIso8601ZuluString())->toBe('2027-01-26T10:15:00Z')
        ->and($full->basePlanId)->toBe('yearly')
        ->and($full->autoRenewing)->toBeTrue()
        ->and($full->acknowledged)->toBeTrue()
        ->and($full->linkedPurchaseToken)->toBe('earlier')
        ->and($full->accountId)->toBe('mine')
        ->and($full->expiredPurchaseToken)->toBe('expired')
        ->and($full->expiredAccountId)->toBe('was-mine');

    $empty = PlayPurchase::fromGoogle([]);

    expect($empty->state)->toBe('SUBSCRIPTION_STATE_UNSPECIFIED')
        ->and($empty->productId)->toBeNull()
        ->and($empty->expiresAt)->toBeNull()
        ->and($empty->acknowledged)->toBeFalse();
});

test('a sync takes over what Google says now', function (): void {
    $subscription = PlaySubscription::factory()->create(['purchase_token' => 'token-1', 'synced_at' => now()->subDay()]);
    fakePlay(['token-1' => playPurchase('CANCELED', ['autoRenewingPlan' => ['autoRenewEnabled' => false]], ['acknowledgementState' => 'ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED'])]);

    resolve(SyncPlaySubscription::class)($subscription);

    $fresh = $subscription->fresh();
    expect($fresh?->state)->toBe(PlaySubscription::STATE_CANCELED)
        ->and($fresh?->auto_renewing)->toBeFalse()
        ->and($fresh?->synced_at->isSameMinute(now()))->toBeTrue();
    assertNotAcknowledged();
});

test('only a paid and accepted purchase is acknowledged', function (Closure $make, string $state, bool $acknowledged): void {
    $subscription = $make();
    assert($subscription instanceof PlaySubscription);
    fakePlay([$subscription->purchase_token => playPurchase($state)]);

    resolve(SyncPlaySubscription::class)($subscription);

    expect($subscription->fresh()?->acknowledged_at !== null)->toBe($acknowledged);
})->with([
    'active' => [fn () => PlaySubscription::factory()->unacknowledged()->create(), 'ACTIVE', true],
    'canceled before the acknowledgement' => [fn () => PlaySubscription::factory()->unacknowledged()->create(), 'CANCELED', true],
    'grace period' => [fn () => PlaySubscription::factory()->unacknowledged()->create(), 'IN_GRACE_PERIOD', true],
    'pending' => [fn () => PlaySubscription::factory()->pending()->create(), 'PENDING', false],
    'on hold' => [fn () => PlaySubscription::factory()->unacknowledged()->create(), 'ON_HOLD', false],
    'expired' => [fn () => PlaySubscription::factory()->unacknowledged()->create(), 'EXPIRED', false],
    'refused' => [fn () => PlaySubscription::factory()->refused()->create(), 'ACTIVE', false],
]);

test('a purchase Google has dropped is over, but not before its end', function (): void {
    $ended = PlaySubscription::factory()->canceled()->create(['expires_at' => now()->subDays(70)]);
    $pending = PlaySubscription::factory()->pending()->create();
    $running = PlaySubscription::factory()->create();
    fakePlay([], unknownStatus: 410);
    $sync = resolve(SyncPlaySubscription::class);

    expect($sync($ended)->state)->toBe(PlaySubscription::STATE_EXPIRED)
        ->and($sync($pending)->state)->toBe(PlaySubscription::STATE_EXPIRED)
        ->and(static fn () => $sync($running))->toThrow(GoogleApiFailed::class)
        ->and($running->fresh()?->isEntitled())
        ->toBeTrue();
});

test('canceling stops the payments in a way the person cannot undo in Google Play', function (): void {
    fakePlay([]);

    resolve(PlayDeveloperApi::class)->cancel('token/1');

    Http::assertSent(static fn (Request $request): bool => $request->url() === playPurchasesUrl('subscriptionsv2/tokens/token%2F1:cancel')
        && $request->data() === ['cancellationContext' => ['cancellationType' => 'DEVELOPER_REQUESTED_STOP_PAYMENTS']]);
});

test('a notification about a subscription is checked on the queue', function (Closure $notify, bool $queued): void {
    Queue::fake();
    fakeGoogleKeys();

    $response = $notify();
    assert($response instanceof TestResponse);
    $response->assertNoContent();

    expect($response->headers->getCookies())
        ->toBeEmpty();
    Queue::assertPushedTimes(HandlePlayPurchase::class, $queued ? 1 : 0);

    if ($queued) {
        Queue::assertPushed(HandlePlayPurchase::class, static fn (HandlePlayPurchase $job): bool => $job->purchaseToken === 'token-1');
    }
})->with([
    'renewed' => [fn (): TestResponse => notifyPlay(['subscriptionNotification' => ['version' => '1.0', 'notificationType' => 2, 'purchaseToken' => 'token-1']]), true],
    'a type from later' => [fn (): TestResponse => notifyPlay(['subscriptionNotification' => ['notificationType' => 999, 'purchaseToken' => 'token-1']]), true],
    'refunded' => [fn (): TestResponse => notifyPlay(['voidedPurchaseNotification' => ['purchaseToken' => 'token-1', 'orderId' => 'GPA.1', 'productType' => 1, 'refundType' => 1]]), true],
    'a refunded one-time product' => [fn (): TestResponse => notifyPlay(['voidedPurchaseNotification' => ['purchaseToken' => 'token-1', 'productType' => 2]]), false],
    'a test' => [fn (): TestResponse => notifyPlay(['testNotification' => ['version' => '1.0']]), false],
    'another app' => [fn (): TestResponse => notifyPlay(['packageName' => 'com.example.other', 'subscriptionNotification' => ['purchaseToken' => 'token-1']]), false],
    'no token' => [fn (): TestResponse => notifyPlay(['subscriptionNotification' => ['notificationType' => 2]]), false],
]);

test('a signed notification that cannot be read is not sent again', function (array $body): void {
    Queue::fake();
    fakeGoogleKeys();

    $this->withToken(pubSubToken())->postJson('/webhooks/google-play', $body)->assertNoContent();

    Queue::assertNothingPushed();
})->with(['empty' => [[]], 'not base64' => [['message' => ['data' => '%%%']]], 'not JSON' => [['message' => ['data' => base64_encode('hello')]]], 'not text' => [['message' => ['data' => ['x']]]]]);

test('a notification Google did not send is refused', function (Closure $token): void {
    Queue::fake();
    fakeGoogleKeys();

    $signed = $token();
    assert(is_string($signed));
    notifyPlay(['subscriptionNotification' => ['purchaseToken' => 'token-1']], $signed)->assertUnauthorized();

    Queue::assertNothingPushed();
})->with([
    'none' => [fn (): string => ''],
    'not a token' => [fn (): string => 'nonsense'],
    'another audience' => [fn (): string => pubSubToken(['aud' => 'https://other.example'])],
    'another service account' => [fn (): string => pubSubToken(['email' => 'someone@example.com'])],
    'an address Google did not verify' => [fn (): string => pubSubToken(['email_verified' => false])],
    'another issuer' => [fn (): string => pubSubToken(['iss' => 'https://issuer.example'])],
    'expired' => [fn (): string => pubSubToken(['exp' => now()->subMinute()->getTimestamp()])],
    'signed with another key' => [function (): string {
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]) ?: throw new RuntimeException('No key.'), $other);

        return pubSubToken(privateKey: is_string($other) ? $other : '');
    }],
    'signed with a shared secret' => [fn (): string => JWT::encode(['aud' => 'x'], str_repeat('s', 64), 'HS256', 'key-1')],
]);

test('no notification gets in while its audience or sender is not set', function (string $setting): void {
    Config::set($setting, '');
    fakeGoogleKeys();

    notifyPlay([], pubSubToken([Str::afterLast($setting, '_') === 'audience' ? 'aud' : 'email' => '']))->assertUnauthorized();
})->with(['android.play_billing.rtdn_audience', 'android.play_billing.rtdn_service_account']);

test('Google sends the notification again when its keys cannot be read', function (): void {
    Exceptions::fake();
    Http::fake([GoogleIdTokens::KEYS_URL => Http::response('', 503)]);

    notifyPlay([])->assertServerError();
});

test('Google\'s keys are read once an hour', function (): void {
    fakeGoogleKeys();

    notifyPlay([])->assertNoContent();
    notifyPlay([])->assertNoContent();

    Http::assertSentCount(1);
});

test('a notification about a known purchase brings it up to date', function (): void {
    $subscription = PlaySubscription::factory()->create(['purchase_token' => 'token-1']);
    fakePlay(['token-1' => playPurchase('ON_HOLD')]);

    runPlayJob('token-1');

    expect($subscription->fresh()?->state)->toBe(PlaySubscription::STATE_ON_HOLD);
});

test('a purchase nobody sent in goes to the account it was made for', function (Closure $fake): void {
    $owner = User::factory()->create(['play_account_id' => 'b7f3c1de-0000-4000-8000-000000000001']);
    PlaySubscription::factory()->for($owner)->expired()->create(['purchase_token' => 'earlier']);
    User::factory()->create(['play_account_id' => 'b7f3c1de-0000-4000-8000-000000000002']);
    $fake();

    runPlayJob('token-1');

    $row = PlaySubscription::query()->where('purchase_token', 'token-1')->sole();
    expect($row->user_id)->toBe($owner->id)->and($row->acknowledged_at)->not->toBeNull();
})->with([
    'it replaced a known one' => [fn () => fakePlay(['token-1' => playPurchase(purchase: ['linkedPurchaseToken' => 'earlier'])])],
    'a known one, bought again in Google Play' => [fn () => fakePlay(['token-1' => playPurchase(purchase: ['outOfAppPurchaseContext' => ['expiredPurchaseToken' => 'earlier']])])],
    'by the account id' => [fn () => fakePlay(['token-1' => playPurchase(purchase: ['externalAccountIdentifiers' => ['obfuscatedExternalAccountId' => 'b7f3c1de-0000-4000-8000-000000000001']])])],
    'by the account id of the expired one' => [fn () => fakePlay(['token-1' => playPurchase(purchase: ['outOfAppPurchaseContext' => ['expiredPurchaseToken' => 'unknown', 'expiredExternalAccountIdentifiers' => ['obfuscatedExternalAccountId' => 'b7f3c1de-0000-4000-8000-000000000001']]])])],
]);

test('the account named at the purchase goes before the one it follows', function (): void {
    $buyer = User::factory()->create(['play_account_id' => 'b7f3c1de-0000-4000-8000-000000000001']);
    PlaySubscription::factory()->expired()->create(['purchase_token' => 'earlier']);
    fakePlay(['token-1' => playPurchase(purchase: ['linkedPurchaseToken' => 'earlier', 'externalAccountIdentifiers' => ['obfuscatedExternalAccountId' => 'b7f3c1de-0000-4000-8000-000000000001']])]);

    runPlayJob('token-1');

    expect(PlaySubscription::query()->where('purchase_token', 'token-1')->sole()->user_id)->toBe($buyer->id);
});

test('a payment that goes through after the person subscribed at Stripe is refused', function (): void {
    $user = User::factory()->create();
    $subscription = PlaySubscription::factory()->for($user)->pending()->create(['purchase_token' => 'token-1']);
    subscribeUser($user);
    fakePlay(['token-1' => playPurchase()]);

    runPlayJob('token-1');

    expect($subscription->fresh()?->refused_reason)->toBe(PlayRefusal::StripeActive)
        ->and($subscription->fresh()?->state)->toBe(PlaySubscription::STATE_ACTIVE);
    assertNotAcknowledged();
});

test('a pending payment decides nothing yet, whatever the account has', function (): void {
    $user = User::factory()->create(['play_account_id' => 'b7f3c1de-0000-4000-8000-000000000001']);
    $stripe = subscribeUser($user);
    $named = ['externalAccountIdentifiers' => ['obfuscatedExternalAccountId' => 'b7f3c1de-0000-4000-8000-000000000001']];
    fakePlay(['token-1' => playPurchase('PENDING', purchase: $named)]);
    runPlayJob('token-1');

    $row = PlaySubscription::query()->sole();
    expect($row->refused_reason)->toBeNull();
    assertNotAcknowledged();

    $stripe->forceFill(['stripe_status' => 'canceled', 'ends_at' => now()->subMinute()])->save();
    fakePlay(['token-1' => playPurchase(purchase: $named)]);
    runPlayJob('token-1');

    expect($row->refresh()->isEntitled())->toBeTrue()->and($row->acknowledged_at)->not->toBeNull();
});

test('a payment that goes through is accepted when nothing else gives Pro', function (): void {
    $subscription = PlaySubscription::factory()->pending()->create(['purchase_token' => 'token-1']);
    fakePlay(['token-1' => playPurchase()]);

    runPlayJob('token-1');

    expect($subscription->fresh()?->isEntitled())->toBeTrue()
        ->and($subscription->fresh()?->acknowledged_at)->not->toBeNull();
});

test('a purchase is checked by one job at a time', function (): void {
    Sleep::fake(syncWithCarbon: true);
    $subscription = PlaySubscription::factory()->create(['purchase_token' => 'token-1']);
    fakePlay(['token-1' => playPurchase('EXPIRED')]);
    Cache::lock("billing:play:{$subscription->user_id}", 60)->get();

    expect(static fn () => runPlayJob('token-1'))->toThrow(LockTimeoutException::class);

    Http::assertNothingSent();
});

test('a purchase without an account here is left alone', function (Closure $fake): void {
    $fake();

    runPlayJob('token-1');

    expect(PlaySubscription::query()->count())->toBe(0);
    assertNotAcknowledged();
})->with([
    'no account in it' => [fn () => fakePlay(['token-1' => playPurchase()])],
    'an unknown account' => [fn () => fakePlay(['token-1' => playPurchase(purchase: ['externalAccountIdentifiers' => ['obfuscatedExternalAccountId' => 'b7f3c1de-0000-4000-8000-000000000009']])])],
    'no uuid' => [fn () => fakePlay(['token-1' => playPurchase(purchase: ['externalAccountIdentifiers' => ['obfuscatedExternalAccountId' => 'x']])])],
    'unknown to Google' => [fn () => fakePlay([])],
]);

test('the purchase token is not readable in the queue', function (): void {
    Config::set('queue.default', 'database');

    dispatch(new HandlePlayPurchase('token-secret'));

    $payload = DB::table('jobs')->value('payload');
    expect($payload)->toBeString()->toContain('HandlePlayPurchase')->not->toContain('token-secret');
});

test('the hourly run asks about purchases that may be out of date, the nightly one about all recent ones', function (): void {
    Queue::fake();
    $rows = [
        'fine' => PlaySubscription::factory(),
        'not acknowledged' => PlaySubscription::factory()->unacknowledged(),
        'pending' => PlaySubscription::factory()->pending(),
        'past its date' => PlaySubscription::factory()->canceled()->state(['expires_at' => now()->subMinute()]),
        'on hold' => PlaySubscription::factory()->onHold(),
        'refused' => PlaySubscription::factory()->refused(),
        'just ended' => PlaySubscription::factory()->expired(),
        'ended long ago' => PlaySubscription::factory()->expired()->state(['expires_at' => now()->subDays(31)]),
        'ended without acknowledgement' => PlaySubscription::factory()->expired()->unacknowledged()->state(['expires_at' => now()->subDays(31)]),
    ];

    foreach ($rows as $name => $row) {
        $row->create(['purchase_token' => $name]);
    }

    $queued = static fn (): array => Queue::pushed(HandlePlayPurchase::class)->pluck('purchaseToken')->sort()->values()->all();

    $this->artisan('dipcatch:sync-play-subscriptions')->assertSuccessful();
    expect($queued())->toBe(['not acknowledged', 'on hold', 'past its date', 'pending']);

    Queue::fake();
    $this->artisan('dipcatch:sync-play-subscriptions', ['--all' => true])->assertSuccessful();
    expect($queued())->toBe(['fine', 'just ended', 'not acknowledged', 'on hold', 'past its date', 'pending', 'refused']);
});

test('an account that pays twice is reported once a day', function (): void {
    Queue::fake();
    Exceptions::fake();
    $double = User::factory()->create();
    subscribeUser($double);
    PlaySubscription::factory()->for($double)->create();
    $refused = User::factory()->create();
    subscribeUser($refused);
    PlaySubscription::factory()->for($refused)->refused()->create();
    PlaySubscription::factory()->create();

    $this->artisan('dipcatch:sync-play-subscriptions')->assertSuccessful();
    $this->artisan('dipcatch:sync-play-subscriptions')->assertSuccessful();

    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(static fn (RuntimeException $exception): bool => str_contains($exception->getMessage(), "Account {$double->id} pays for Pro at both"));

    $this->travel(25)->hours();
    $this->artisan('dipcatch:sync-play-subscriptions')->assertSuccessful();
    Exceptions::assertReportedCount(2);
});

test('nothing is asked while Google Play is not set up', function (): void {
    Queue::fake();
    Config::set('android.play_billing.service_account', '');
    PlaySubscription::factory()->unacknowledged()->create();

    $this->artisan('dipcatch:sync-play-subscriptions')->assertSuccessful();

    Queue::assertNothingPushed();
});

test('the check runs every hour, and in full at three at night', function (): void {
    // The schedule is filled when the console starts.
    $this->artisan('schedule:list')->assertSuccessful();
    $events = collect(resolve(Schedule::class)->events())
        ->filter(static fn (Event $event): bool => str_contains((string) $event->command, 'dipcatch:sync-play-subscriptions'))
        ->mapWithKeys(static fn (Event $event): array => [str_contains((string) $event->command, '--all') ? 'all' : 'due' => $event->expression]);

    expect($events->all())->toBe(['due' => '0 * * * *', 'all' => '0 3 * * *']);
});

<?php declare(strict_types=1);

use App\Actions\Billing\ConfirmPlayPurchase;
use App\Billing\GooglePlay\PlayBillingGate;
use App\Billing\GooglePlay\PlayConfirmation;
use App\Billing\GooglePlay\PlayRefusal;
use App\Billing\ProUsers;
use App\Jobs\HandlePlayPurchase;
use App\Models\PlaySubscription;
use App\Models\User;
use App\Services\Google\GoogleAccessTokens;
use App\Services\Google\GoogleApiFailed;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Laravel\Cashier\Subscription;
use Symfony\Component\HttpFoundation\Response;

/** What the app sends in after a purchase in Google Play. */
beforeEach(function (): void {
    Cache::flush();
    Http::preventStrayRequests();
    configurePlayBilling();
});

/**
 * @return TestResponse<Response>
 */
function confirmPlay(string $token = 'token-1', ?bool $recovery = null): TestResponse
{
    return test()->postJson('/api/mobile/v1/billing/play/purchases', ['purchase_token' => $token, ...($recovery === null ? [] : ['recovery' => $recovery])]);
}

test('a purchase turns Pro on and is acknowledged', function (): void {
    $me = mobileUser(User::factory()->create(['play_account_id' => 'b7f3c1de-0000-4000-8000-000000000001']));
    fakePlay(['token-1' => playPurchase(purchase: ['externalAccountIdentifiers' => ['obfuscatedExternalAccountId' => 'b7f3c1de-0000-4000-8000-000000000001']])]);

    confirmPlay()->assertOk()
        ->assertJsonPath('result', 'pro')
        ->assertJsonPath('message', 'Pro is on.')
        ->assertJsonPath('billing.status.kind', 'play')
        ->assertJsonPath('billing.can_buy', false);
    $this->getJson('/api/mobile/v1/me')->assertOk()
        ->assertJsonPath('plan', 'pro')
        ->assertJsonPath('limits.products_max', Config::integer('plans.pro.max_products'));

    $row = PlaySubscription::query()->sole();
    expect($row->user_id)->toBe($me->id)
        ->and($row->product_id)->toBe('pro')
        ->and($row->base_plan_id)->toBe('monthly')
        ->and($row->purchase_token)->toBe('token-1')
        ->and($row->state)->toBe(PlaySubscription::STATE_ACTIVE)
        ->and($row->expires_at?->isSameDay(now()->addMonth()))->toBeTrue()
        ->and($row->auto_renewing)->toBeTrue()
        ->and($row->latest_order_id)->toBe('GPA.1111-2222-3333-44444')
        ->and($row->acknowledged_at)->not->toBeNull()
        ->and($row->isEntitled())->toBeTrue();
    Http::assertSent(static fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === playPurchasesUrl('subscriptions/pro/tokens/token-1:acknowledge')
        && $request->hasHeader('Authorization', 'Bearer google-token'));
});

test('messages follow the language of the phone', function (): void {
    mobileUser();
    fakePlay(['token-1' => playPurchase()]);

    $this->withHeader('Accept-Language', 'nl');
    confirmPlay()->assertOk()->assertJsonPath('message', 'Pro staat aan.');
});

test('sending the same purchase in again gives the same answer, and asks Google at most once an hour', function (): void {
    mobileUser();
    fakePlay(['token-1' => playPurchase(purchase: ['acknowledgementState' => 'ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED'])]);
    $asked = static fn (): int => Http::recorded(static fn (Request $request): bool => $request->url() === playPurchasesUrl('subscriptionsv2/tokens/token-1'))->count();

    confirmPlay()->assertOk();
    confirmPlay()->assertOk()->assertJsonPath('result', 'pro')->assertJsonPath('message', 'Pro is on.');
    confirmPlay(recovery: true)->assertOk()->assertJsonPath('result', 'pro')->assertJsonPath('message', null);
    expect($asked())->toBe(1);

    $this->travel(61)->minutes();
    confirmPlay(recovery: true)->assertOk();

    expect($asked())->toBe(2)->and(PlaySubscription::query()->count())->toBe(1);
});

test('a purchase nobody confirmed before is told, also when the app finds it at a later start', function (): void {
    mobileUser();
    fakePlay(['token-1' => playPurchase()]);

    confirmPlay(recovery: true)->assertOk()->assertJsonPath('result', 'pro')->assertJsonPath('message', 'Pro is on.');
});

test('a purchase of another account stays there', function (?bool $recovery, string $message): void {
    $theirs = PlaySubscription::factory()->create(['purchase_token' => 'token-1']);
    mobileUser();

    confirmPlay(recovery: $recovery)->assertUnprocessable()
        ->assertJsonPath('error.code', 'purchase_refused')
        ->assertJsonPath('error.message', $message);

    expect($theirs->fresh()?->user_id)->toBe($theirs->user_id);
    Http::assertNothingSent();
})->with([
    'after a purchase' => [null, 'This Google Play subscription belongs to another DipCatch account.'],
    'in recovery' => [true, ''],
]);

test('a purchase made for another account is not taken over', function (?string $myAccountId): void {
    mobileUser(User::factory()->create(['play_account_id' => $myAccountId]));
    fakePlay(['token-1' => playPurchase(purchase: ['externalAccountIdentifiers' => ['obfuscatedExternalAccountId' => 'b7f3c1de-0000-4000-8000-000000000001']])]);

    confirmPlay()->assertUnprocessable()->assertJsonPath('error.message', 'This Google Play subscription belongs to another DipCatch account.');

    expect(PlaySubscription::query()->count())->toBe(0);
    assertNotAcknowledged();
})->with(['another id' => ['b7f3c1de-0000-4000-8000-000000000002'], 'no id yet' => [null]]);

test('a purchase that follows one of another account is not taken over', function (Closure $fake): void {
    $owner = User::factory()->create(['play_account_id' => 'b7f3c1de-0000-4000-8000-000000000001']);
    PlaySubscription::factory()->for($owner)->expired()->create(['purchase_token' => 'earlier']);
    mobileUser();
    $fake();

    confirmPlay()->assertUnprocessable()->assertJsonPath('error.message', 'This Google Play subscription belongs to another DipCatch account.');

    expect(PlaySubscription::query()->where('purchase_token', 'token-1')->exists())->toBeFalse();
    assertNotAcknowledged();
})->with([
    'it replaced theirs' => [fn () => fakePlay(['token-1' => playPurchase(purchase: ['linkedPurchaseToken' => 'earlier'])])],
    'theirs, bought again in Google Play' => [fn () => fakePlay(['token-1' => playPurchase(purchase: ['outOfAppPurchaseContext' => ['expiredPurchaseToken' => 'earlier']])])],
    'by the account id of the expired one' => [fn () => fakePlay(['token-1' => playPurchase(purchase: ['outOfAppPurchaseContext' => ['expiredExternalAccountIdentifiers' => ['obfuscatedExternalAccountId' => 'b7f3c1de-0000-4000-8000-000000000001']]])])],
]);

test('the refund is announced when a payment goes through beside a Stripe subscription', function (): void {
    $me = mobileUser();
    PlaySubscription::factory()->for($me)->pending()->create(['purchase_token' => 'token-1']);
    subscribeUser($me);
    fakePlay(['token-1' => playPurchase()]);

    confirmPlay(recovery: true)->assertUnprocessable()->assertJsonPath('error.message', 'You already have Pro. Google Play refunds this purchase within 3 days.');
    confirmPlay(recovery: true)->assertUnprocessable()->assertJsonPath('error.message', '');
    assertNotAcknowledged();
});

test('a refund decided on a notification is announced once by the app', function (): void {
    $me = mobileUser(User::factory()->create(['play_account_id' => 'b7f3c1de-0000-4000-8000-000000000001']));
    subscribeUser($me);
    fakePlay(['token-1' => playPurchase(purchase: ['externalAccountIdentifiers' => ['obfuscatedExternalAccountId' => 'b7f3c1de-0000-4000-8000-000000000001']])]);
    dispatch_sync(new HandlePlayPurchase('token-1'));

    confirmPlay(recovery: true)->assertUnprocessable()->assertJsonPath('error.message', 'You already have Pro. Google Play refunds this purchase within 3 days.');
    confirmPlay(recovery: true)->assertUnprocessable()->assertJsonPath('error.message', '');
});

test('a token without a DipCatch purchase behind it is refused', function (Closure $fake): void {
    mobileUser();
    $fake();

    confirmPlay()->assertUnprocessable()
        ->assertJsonPath('error.code', 'purchase_refused')
        ->assertJsonPath('error.message', 'This purchase cannot be used for this account.');
    confirmPlay(recovery: true)->assertUnprocessable()->assertJsonPath('error.message', '');

    expect(PlaySubscription::query()->count())->toBe(0);
})->with([
    'made up' => [fn () => fakePlay([], unknownStatus: 400)],
    'not found' => [fn () => fakePlay([], unknownStatus: 404)],
    'long gone' => [fn () => fakePlay([], unknownStatus: 410)],
    'another product' => [fn () => fakePlay(['token-1' => playPurchase(lineItem: ['productId' => 'other'])])],
]);

test('a request without a usable token is refused', function (mixed $token): void {
    mobileUser();

    $this->postJson('/api/mobile/v1/billing/play/purchases', ['purchase_token' => $token])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid_input');
})->with(['empty' => [''], 'missing' => [null], 'not text' => [[['x']]]]);

test('a purchase this account may not have is kept, never acknowledged, and the refund is announced', function (Closure $account, PlayRefusal $reason, string $message): void {
    $me = mobileUser();
    $account($me);
    fakePlay(['token-1' => playPurchase()]);

    confirmPlay(recovery: true)->assertUnprocessable()
        ->assertJsonPath('error.code', 'purchase_refused')
        ->assertJsonPath('error.message', $message);
    confirmPlay()->assertUnprocessable()->assertJsonPath('error.message', $message);
    confirmPlay(recovery: true)->assertUnprocessable()->assertJsonPath('error.message', '');

    $row = PlaySubscription::query()->where('purchase_token', 'token-1')->sole();
    expect($row->refused_reason)->toBe($reason)
        ->and($row->isEntitled())->toBeFalse()
        ->and($row->isLive())->toBeFalse();
    assertNotAcknowledged();
})->with([
    'blocked' => [fn (User $me) => $me->forceFill(['billing_blocked_at' => now()])->save(), PlayRefusal::Blocked, 'This account cannot buy Pro. Google Play refunds this purchase within 3 days.'],
    'comped' => [fn (User $me) => $me->forceFill(['comped_until' => now()->addYear()])->save(), PlayRefusal::Comped, 'You already have Pro. Google Play refunds this purchase within 3 days.'],
    'paying at Stripe' => [fn (User $me): Subscription => subscribeUser($me), PlayRefusal::StripeActive, 'You already have Pro. Google Play refunds this purchase within 3 days.'],
    'paid at Stripe a moment ago' => [function (User $me): void {
        $me->forceFill(['stripe_checkout_session_id' => 'cs_1'])->save();
        fakeCheckoutSession('complete');
    }, PlayRefusal::StripeActive, 'You already have Pro. Google Play refunds this purchase within 3 days.'],
]);

test('an account trial is no reason to refuse', function (): void {
    mobileUser(User::factory()->create(['trial_ends_at' => now()->addWeek()]));
    fakePlay(['token-1' => playPurchase()]);

    confirmPlay()->assertOk()->assertJsonPath('result', 'pro');
});

test('an open Stripe checkout is ended, so nobody pays twice', function (): void {
    mobileUser(User::factory()->create(['stripe_checkout_session_id' => 'cs_1']));
    $sessions = fakeCheckoutSession('open');
    fakePlay(['token-1' => playPurchase()]);

    confirmPlay()->assertOk()->assertJsonPath('result', 'pro');

    expect($sessions)->toHaveProperty('expired', ['cs_1']);
});

test('Stripe being away does not keep Pro from someone who paid at Google', function (?string $status, bool $expireFails, int $reports): void {
    Exceptions::fake();
    mobileUser(User::factory()->create(['stripe_checkout_session_id' => 'cs_1']));
    fakeCheckoutSession($status, $expireFails);
    fakePlay(['token-1' => playPurchase()]);

    confirmPlay()->assertOk()->assertJsonPath('result', 'pro');

    Exceptions::assertReportedCount($reports);
})->with(['no answer' => [null, false, 0], 'the session cannot be ended' => ['open', true, 1]]);

test('a checkout paid at the last moment counts as a Stripe subscription', function (): void {
    Exceptions::fake();
    mobileUser(User::factory()->create(['stripe_checkout_session_id' => 'cs_1']));
    fakeCheckoutSession('open', expireFails: true, statusAfterFailure: 'complete');
    fakePlay(['token-1' => playPurchase()]);

    confirmPlay()->assertUnprocessable()->assertJsonPath('error.code', 'purchase_refused');

    expect(PlaySubscription::query()->sole()->refused_reason)->toBe(PlayRefusal::StripeActive);
    assertNotAcknowledged();
});

test('an earlier subscription whose renewal was missed still counts', function (): void {
    $me = mobileUser();
    PlaySubscription::factory()->for($me)->create(['purchase_token' => 'first', 'expires_at' => now()->subHours(3)]);
    fakePlay(['first' => playPurchase(), 'token-1' => playPurchase()]);

    confirmPlay()->assertUnprocessable();

    expect(PlaySubscription::query()->where('purchase_token', 'token-1')->sole()->refused_reason)->toBe(PlayRefusal::PlayActive);
});

test('a second live subscription is refused, after Google confirms the first still runs', function (string $firstNow, bool $refused): void {
    $me = mobileUser();
    PlaySubscription::factory()->for($me)->create(['purchase_token' => 'first']);
    fakePlay(['first' => playPurchase($firstNow), 'token-1' => playPurchase()]);

    $response = confirmPlay();

    expect($response->status())->toBe($refused ? 422 : 200)
        ->and(PlaySubscription::query()->where('purchase_token', 'token-1')->sole()->refused_reason)->toBe($refused ? PlayRefusal::PlayActive : null);
})->with([
    'running' => ['ACTIVE', true],
    'on hold' => ['ON_HOLD', true],
    'ended without word' => ['EXPIRED', false],
]);

test('a purchase that replaces the one before it is accepted', function (): void {
    $me = mobileUser();
    PlaySubscription::factory()->for($me)->create(['purchase_token' => 'first']);
    fakePlay(['token-1' => playPurchase(purchase: ['linkedPurchaseToken' => 'first'])]);

    confirmPlay()->assertOk()->assertJsonPath('result', 'pro');

    expect(PlaySubscription::query()->where('purchase_token', 'token-1')->sole()->linked_purchase_token)->toBe('first');
});

test('a payment that is still open gives nothing yet, and is asked for again each time', function (): void {
    mobileUser();
    fakePlay(['token-1' => playPurchase('PENDING', ['expiryTime' => null])]);

    confirmPlay()->assertOk()->assertJsonPath('result', 'pending')->assertJsonPath('message', 'Google Play is still processing the payment. Pro starts when it completes.');
    assertNotAcknowledged();

    fakePlay(['token-1' => playPurchase()]);
    confirmPlay()->assertOk()->assertJsonPath('result', 'pro');

    expect(PlaySubscription::query()->sole()->acknowledged_at)->not->toBeNull();
});

test('a purchase that gives nothing now says so', function (string $state): void {
    mobileUser();
    fakePlay(['token-1' => playPurchase($state, ['expiryTime' => now()->subDay()->toIso8601ZuluString()])]);

    confirmPlay()->assertOk()->assertJsonPath('result', 'none')->assertJsonPath('message', null);
    assertNotAcknowledged();
})->with(['EXPIRED', 'ON_HOLD', 'PAUSED', 'PENDING_PURCHASE_CANCELED', 'A_STATE_FROM_LATER']);

test('Pro is on when the acknowledgement fails, and the next check tries again', function (): void {
    Exceptions::fake();
    mobileUser();
    fakePlay(['token-1' => playPurchase()], acknowledgeStatus: 503);

    confirmPlay()->assertOk()->assertJsonPath('result', 'pro');

    $row = PlaySubscription::query()->sole();
    expect($row->acknowledged_at)->toBeNull()->and($row->isEntitled())->toBeTrue();
    Exceptions::assertReported(static fn (GoogleApiFailed $exception): bool => $exception->getCode() === 503 && ! str_contains($exception->getMessage(), 'token-1'));
});

test('when Google does not answer, the app is told to try again and nothing is stored', function (Closure $fake): void {
    Exceptions::fake();
    mobileUser();
    $fake();

    confirmPlay()->assertServiceUnavailable()->assertJsonPath('error.code', 'try_again_later');

    expect(PlaySubscription::query()->count())->toBe(0);
    Exceptions::assertNotReported(static fn (GoogleApiFailed $exception): bool => str_contains((string) $exception, 'token-1'));
    Exceptions::assertReported(GoogleApiFailed::class);
})->with([
    'an error' => [fn () => fakePlay([], unknownStatus: 500)],
    'no access' => [fn () => fakePlay([], unknownStatus: 403)],
    'no connection' => [fn () => Http::fake([
        GoogleAccessTokens::TOKEN_URL => Http::response(['access_token' => 'google-token', 'expires_in' => 3600]),
        'androidpublisher.googleapis.com/*' => Http::failedConnection('cURL error 28 for ' . playPurchasesUrl('subscriptionsv2/tokens/token-1')),
    ])],
]);

test('a purchase that is being confirmed elsewhere is waited for, then left to the next try', function (): void {
    Exceptions::fake();
    $me = mobileUser();
    Cache::lock("billing:play:{$me->id}", 60)->get();
    // Each wait moves the clock, so the test does not sit out the ten seconds.
    Sleep::fake(syncWithCarbon: true);

    confirmPlay()->assertServiceUnavailable()->assertJsonPath('error.code', 'try_again_later');
});

test('what is paid for is confirmed after the sale closed', function (): void {
    Config::set('android.play_billing.enabled', false);
    Config::set('plans.enabled', false);
    $me = mobileUser();
    fakePlay(['token-1' => playPurchase()]);

    expect(PlayBillingGate::isOpenFor($me))->toBeFalse();
    confirmPlay()->assertOk()->assertJsonPath('result', 'pro');
});

test('without a Google key there is nothing to confirm', function (string $setting): void {
    Config::set($setting, '');
    mobileUser();

    confirmPlay()->assertUnprocessable()->assertJsonPath('error.code', 'not_for_sale');
    Http::assertNothingSent();
})->with(['android.package_name', 'android.play_billing.service_account', 'android.play_billing.product']);

test('the sale is open to everyone, to testers only, or to nobody', function (bool $enabled, bool $stripeOpen, bool $tester, bool $open): void {
    $user = User::factory()->create();
    Config::set('android.play_billing.enabled', $enabled);
    Config::set('android.play_billing.tester_ids', $tester ? [(string) $user->id] : ['0']);
    Config::set('plans.enabled', $stripeOpen ? null : false);

    expect(PlayBillingGate::isOpenFor($user))->toBe($open);
})->with([
    'open' => [true, true, false, true],
    'closed' => [false, true, false, false],
    'closed, for a tester' => [false, true, true, true],
    'DipCatch sells nothing' => [true, false, true, false],
]);

test('a purchase that another account replaced gives nothing any more, also after Google calls it paid', function (): void {
    $before = User::factory()->create();
    PlaySubscription::factory()->for($before)->canceled()->create(['purchase_token' => 'first', 'expires_at' => now()->addDays(300)]);
    $me = mobileUser(User::factory()->create(['play_account_id' => 'b7f3c1de-0000-4000-8000-000000000001']));
    fakePlay([
        'first' => playPurchase('CANCELED', ['expiryTime' => now()->addDays(300)->toIso8601ZuluString(), 'autoRenewingPlan' => ['autoRenewEnabled' => false]]),
        'token-1' => playPurchase(purchase: [
            'linkedPurchaseToken' => 'first',
            'externalAccountIdentifiers' => ['obfuscatedExternalAccountId' => 'b7f3c1de-0000-4000-8000-000000000001'],
        ]),
    ]);
    expect($before->isPro())->toBeTrue();

    confirmPlay()->assertOk()->assertJsonPath('result', 'pro');
    dispatch_sync(new HandlePlayPurchase('first'));

    expect($before->fresh()?->isPro())->toBeFalse()
        ->and($before->fresh()?->hasLivePlaySubscription())->toBeFalse()
        ->and($me->fresh()?->isPro())->toBeTrue()
        ->and(ProUsers::ids()->pluck('id')->all())->toBe([$me->id]);
});

test('a purchase that comes in after the one that replaced it gives nothing', function (): void {
    PlaySubscription::factory()->create(['purchase_token' => 'second', 'linked_purchase_token' => 'token-1']);
    $me = mobileUser();
    fakePlay(['token-1' => playPurchase('CANCELED')]);

    confirmPlay()->assertOk()->assertJsonPath('result', 'none');

    expect($me->fresh()?->isPro())->toBeFalse();
});

test('a replacement that is not paid yet leaves the purchase before it alone', function (): void {
    $me = mobileUser();
    PlaySubscription::factory()->for($me)->create(['purchase_token' => 'first']);
    fakePlay(['token-1' => playPurchase('PENDING', ['expiryTime' => null], ['linkedPurchaseToken' => 'first'])]);

    confirmPlay()->assertOk()->assertJsonPath('result', 'pending');

    expect($me->fresh()?->isPro())->toBeTrue();
});

test('one account cannot send in purchases without end', function (): void {
    mobileUser();
    fakePlay([]);

    foreach (range(1, 10) as $_) {
        confirmPlay()->assertUnprocessable();
    }

    confirmPlay()->assertTooManyRequests()->assertJsonPath('error.code', 'rate_limited');
    $this->postJson('/api/mobile/v1/billing/trial')->assertTooManyRequests();
    $this->getJson('/api/mobile/v1/me')->assertOk();
    Http::assertSentCount(11);
});

test('a Stripe checkout that opened while the purchase waited its turn is ended', function (Closure $confirm): void {
    $me = User::factory()->create(['play_account_id' => 'b7f3c1de-0000-4000-8000-000000000001']);
    // The request read the account before the checkout was stored.
    User::query()->whereKey($me->id)->update(['stripe_checkout_session_id' => 'cs_1']);
    $sessions = fakeCheckoutSession('open');
    fakePlay(['token-1' => playPurchase()]);

    $confirm(resolve(ConfirmPlayPurchase::class), $me);

    expect($sessions)->toHaveProperty('expired', ['cs_1'])
        ->and($me->fresh()?->isPro())->toBeTrue();
})->with([
    'sent in by the app' => [fn (ConfirmPlayPurchase $confirm, User $me): PlayConfirmation => $confirm($me, 'token-1')],
    'told by Google' => [fn (ConfirmPlayPurchase $confirm, User $me) => $confirm->adopt($me, 'token-1')],
]);

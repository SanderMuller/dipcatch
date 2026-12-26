<?php declare(strict_types=1);

use App\Jobs\SendPushToDevice;
use App\Models\MobileDevice;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Notifications\Channels\FcmChannel;
use App\Notifications\Channels\PushChannels;
use App\Notifications\PriceDropNotification;
use App\Notifications\PushesAlerts;
use App\Notifications\TargetPriceNotification;
use App\Notifications\TestNotification;
use App\Notifications\UnitPriceTargetNotification;
use App\Services\Drops\DropOutcome;
use App\Services\Google\FcmClient;
use App\Services\Google\GoogleAccessTokens;
use App\Services\Google\GoogleApiFailed;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Jobs\FakeJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use NotificationChannels\WebPush\WebPushChannel;

/** Push alerts to phones, through Firebase Cloud Messaging. */
beforeEach(function (): void {
    Cache::flush();
    Http::preventStrayRequests();
});

function fcmUrl(): string
{
    return 'https://fcm.googleapis.com/v1/projects/dipcatch-test/messages:send';
}

/**
 * A key made for this test run only.
 *
 * @return array{private: string, public: string}
 */
function fcmKeyPair(): array
{
    static $pair = null;

    if ($pair === null) {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        assert($key instanceof OpenSSLAsymmetricKey);
        openssl_pkey_export($key, $private);
        $details = openssl_pkey_get_details($key);
        assert(is_string($private) && is_array($details) && is_string($details['key']));
        $pair = ['private' => $private, 'public' => $details['key']];
    }

    return $pair;
}

function configureFcm(string $keyId = 'key-1'): void
{
    Config::set('android.fcm.service_account', base64_encode(json_encode([
        'project_id' => 'dipcatch-test',
        'client_email' => 'push@dipcatch-test.iam.gserviceaccount.com',
        'private_key' => fcmKeyPair()['private'],
        'private_key_id' => $keyId,
    ], JSON_THROW_ON_ERROR)));
}

/**
 * @param  array<string, mixed>  $body
 * @param  array<string, string>  $headers
 */
function fakeFcm(int $status = 200, array $body = [], array $headers = []): void
{
    Http::fake([
        GoogleAccessTokens::TOKEN_URL => Http::response(['access_token' => 'google-token', 'expires_in' => 3600, 'token_type' => 'Bearer']),
        fcmUrl() => Http::response($body, $status, $headers),
    ]);
}

/**
 * @return array<string, mixed>
 */
function fcmError(string $status, ?string $code = null): array
{
    return ['error' => ['status' => $status, 'details' => $code === null ? [] : [['@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError', 'errorCode' => $code]]]];
}

function pushUser(bool $browserPush = false): User
{
    return User::factory()->create(['notify_via_email' => false, 'notify_via_filament' => false, 'notify_via_push' => $browserPush]);
}

function pushProduct(User $user, ?string $imageUrl = 'https://cdn.example.com/coffee.jpg'): Product
{
    $product = Product::factory()->for($user)->create(['title' => 'Coffee', 'currency' => 'EUR', 'image_url' => $imageUrl]);
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1', 'currency' => 'EUR', 'current_price' => '1.69', 'pack_quantity' => '200.00', 'pack_unit' => 'g']);
    $product->refresh()->recomputeCheapestShop();

    return $product->refresh();
}

function pushDrop(Product $product): PriceDropNotification
{
    return new PriceDropNotification($product, new DropOutcome(
        belowThreshold: true,
        needsConfirmation: false,
        referencePrice: '2.00',
        referenceKind: 'median_30d',
        dropAbsolute: '0.31',
        dropPercent: '15.50',
        thresholdAbs: '0.10',
        thresholdPct: '10.00',
    ), 'event-id');
}

function pushJob(MobileDevice $device): SendPushToDevice
{
    $job = new SendPushToDevice($device->id, $device->user_id, ['notification' => ['title' => 'Title', 'body' => 'Body']]);
    $job->withFakeQueueInteractions();

    return $job;
}

function runPushJob(SendPushToDevice $job): void
{
    $job->handle(resolve(FcmClient::class));
}

test('a price drop reaches the phone with its text, picture and product', function (): void {
    configureFcm();
    fakeFcm();
    $user = pushUser();
    MobileDevice::factory()->for($user)->create(['push_token' => 'token-a']);
    $product = pushProduct($user);

    $user->notify(pushDrop($product));

    Http::assertSent(static fn (Request $request): bool => $request->url() === fcmUrl()
        && $request->hasHeader('Authorization', 'Bearer google-token')
        && $request->data() === ['message' => [
            'notification' => [
                'title' => 'Price drop: Coffee',
                'body' => 'Coffee is now €1.69 at Albert Heijn',
                'image' => 'https://cdn.example.com/coffee.jpg',
            ],
            'android' => ['notification' => ['channel_id' => 'price-alerts', 'tag' => $product->id]],
            'data' => ['path' => "/app/products/{$product->id}"],
            'token' => 'token-a',
        ]]);
});

test('every alert takes its text from the browser push', function (Closure $make): void {
    Queue::fake();
    $user = pushUser();
    MobileDevice::factory()->for($user)->create();
    $product = pushProduct($user);
    $notification = $make($product);
    assert($notification instanceof Notification && $notification instanceof PushesAlerts);
    $push = $notification->toWebPush($user)->toArray();

    new FcmChannel()->send($user, $notification);

    Queue::assertPushed(SendPushToDevice::class, static fn (SendPushToDevice $job): bool => data_get($job->message, 'notification.title') === $push['title']
        && data_get($job->message, 'notification.body') === $push['body']
        && data_get($job->message, 'data.path') === "/app/products/{$product->id}");
})->with([
    'a price drop' => [pushDrop(...)],
    'a target for the pack' => [fn (Product $product): Notification => new TargetPriceNotification($product, $product->shops()->firstOrFail(), '1.69')],
    'a target per unit' => [fn (Product $product): Notification => new UnitPriceTargetNotification($product, $product->shops()->firstOrFail(), '8.4500')],
]);

test('a test alert has no product to open, and the website\'s own icon is not sent', function (): void {
    Queue::fake();
    $user = pushUser();
    MobileDevice::factory()->for($user)->create();

    new FcmChannel()->send($user, new TestNotification());

    Queue::assertPushed(SendPushToDevice::class, static fn (SendPushToDevice $job): bool => $job->message === [
        'notification' => ['title' => 'DipCatch test', 'body' => 'Push notifications are working.'],
        'android' => ['notification' => ['channel_id' => 'price-alerts']],
    ]);
});

test('each phone of the account gets its own job', function (): void {
    Queue::fake();
    $user = pushUser();
    $devices = MobileDevice::factory()->for($user)->count(2)->create();
    MobileDevice::factory()->create();

    new FcmChannel()->send($user, new TestNotification());

    Queue::assertPushedTimes(SendPushToDevice::class, 2);

    foreach ($devices as $device) {
        Queue::assertPushed(SendPushToDevice::class, static fn (SendPushToDevice $job): bool => $job->deviceId === $device->id && $job->userId === $user->id);
    }
});

test('phones and browsers are switched on apart from each other', function (bool $configured, bool $phone, bool $browser, array $channels): void {
    if ($configured) {
        configureFcm();
    }

    $user = pushUser(browserPush: $browser);

    if ($phone) {
        MobileDevice::factory()->for($user)->create();
    }

    if ($browser) {
        $user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/x', 'k', 'a');
    }

    expect(PushChannels::for($user))->toBe($channels)
        ->and(new TestNotification()->via($user))->toBe($channels)
        ->and(pushDrop(pushProduct($user))->via($user))->toBe($channels);
})->with([
    'a phone' => [true, true, false, [FcmChannel::class]],
    'a browser' => [true, false, true, [WebPushChannel::class]],
    'both' => [true, true, true, [WebPushChannel::class, FcmChannel::class]],
    'neither' => [true, false, false, []],
    'a phone while no key is set' => [false, true, false, []],
    'both while no key is set' => [false, true, true, [WebPushChannel::class]],
]);

test('the Google token is signed with the key, and asked for once', function (): void {
    configureFcm();
    fakeFcm();
    $device = MobileDevice::factory()->create();

    runPushJob(pushJob($device));
    runPushJob(pushJob($device));

    Http::assertSentCount(3);
    Http::assertSent(static function (Request $request): bool {
        if ($request->url() !== GoogleAccessTokens::TOKEN_URL) {
            return false;
        }

        $assertion = $request->data()['assertion'];
        assert(is_string($assertion));
        $claims = (array) JWT::decode($assertion, new Key(fcmKeyPair()['public'], 'RS256'));
        $issuedAt = $claims['iat'] ?? null;
        assert(is_int($issuedAt));

        return $request->data()['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
            && $claims['iss'] === 'push@dipcatch-test.iam.gserviceaccount.com'
            && $claims['aud'] === GoogleAccessTokens::TOKEN_URL
            && $claims['scope'] === 'https://www.googleapis.com/auth/firebase.messaging'
            && $claims['exp'] === $issuedAt + 3600;
    });
});

test('a token is asked for again before it runs out, and for a new key', function (): void {
    configureFcm();
    fakeFcm();
    $device = MobileDevice::factory()->create();

    runPushJob(pushJob($device));
    $this->travel(56)->minutes();
    runPushJob(pushJob($device));
    configureFcm('key-2');
    runPushJob(pushJob($device));

    Http::assertSentCount(6);
});

test('a phone without the app any more is forgotten', function (): void {
    configureFcm();
    fakeFcm(404, fcmError('NOT_FOUND', 'UNREGISTERED'));
    $device = MobileDevice::factory()->create();
    $other = MobileDevice::factory()->create();

    $job = pushJob($device);
    runPushJob($job);

    $job->assertNotFailed();
    $job->assertNotReleased();
    expect(MobileDevice::query()->pluck('id')->all())->toBe([$other->id]);
});

test('a busy Google is asked again later, and longer when it says so', function (int $status, ?string $retryAfter, int $wait): void {
    configureFcm();
    fakeFcm($status, fcmError('UNAVAILABLE'), $retryAfter === null ? [] : ['Retry-After' => $retryAfter]);
    $device = MobileDevice::factory()->create();

    $job = pushJob($device);
    runPushJob($job);

    $job->assertReleased($wait);
    expect($device->fresh())->not->toBeNull();
})->with([
    'too many requests' => [429, null, 60],
    'a server error' => [500, null, 60],
    'a wait from Google' => [503, '120', 120],
    'a wait longer than the queue can hold' => [503, '7200', 900],
]);

test('a refusal that a retry cannot change is reported once and stops', function (int $status, string $googleStatus, ?string $code): void {
    Exceptions::fake();
    configureFcm();
    fakeFcm($status, fcmError($googleStatus, $code));
    $device = MobileDevice::factory()->create();

    $job = pushJob($device);
    runPushJob($job);

    $job->assertFailed();
    $job->assertNotReleased();
    Exceptions::assertReported(static fn (GoogleApiFailed $exception): bool => $exception->getCode() === $status);
    expect($device->fresh())->not->toBeNull();
})->with([
    'a wrong key' => [401, 'UNAUTHENTICATED', null],
    'another project\'s phone' => [403, 'PERMISSION_DENIED', 'SENDER_ID_MISMATCH'],
    'a bad message' => [400, 'INVALID_ARGUMENT', 'INVALID_ARGUMENT'],
    'an unknown project' => [404, 'NOT_FOUND', null],
]);

test('no push token reaches a log or an error', function (int $status): void {
    Exceptions::fake();
    $logged = [];
    Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event->message . json_encode($event->context, JSON_THROW_ON_ERROR);
    });
    configureFcm();
    fakeFcm($status, fcmError('UNKNOWN'));

    runPushJob(pushJob(MobileDevice::factory()->create(['push_token' => 'secret-token'])));

    expect(implode("\n", $logged))->not->toContain('secret-token');
    Exceptions::assertNotReported(static fn (GoogleApiFailed $exception): bool => str_contains((string) $exception, 'secret-token'));
})->with([400, 401, 404, 503]);

test('an alert does not follow a phone to another account', function (): void {
    configureFcm();
    fakeFcm();
    $device = MobileDevice::factory()->create();
    $job = pushJob($device);
    $device->update(['user_id' => User::factory()->create()->id]);

    runPushJob($job);

    Http::assertNothingSent();
    $job->assertNotFailed();
});

test('when Google refuses the key the job fails with its reason, and not with the key', function (): void {
    configureFcm();
    Http::fake([GoogleAccessTokens::TOKEN_URL => Http::response(['error' => 'invalid_grant', 'error_description' => 'Invalid JWT Signature.'], 400)]);

    expect(static fn () => runPushJob(pushJob(MobileDevice::factory()->create())))
        ->toThrow(GoogleApiFailed::class, 'Google sign-in answered 400 (invalid_grant).');
});

test('a key that is no service account is named by its setting', function (string $value): void {
    Config::set('android.fcm.service_account', $value);

    expect(static fn () => runPushJob(pushJob(MobileDevice::factory()->create())))
        ->toThrow(UnexpectedValueException::class, 'android.fcm.service_account is not a base64-encoded service account key with a client_email.');
})->with(['not base64' => ['{"project_id"}'], 'not a key' => [base64_encode('{"project_id":"x"}')]]);

test('the third busy answer is the last: the job fails and says why', function (): void {
    Exceptions::fake();
    configureFcm();
    fakeFcm(503, fcmError('UNAVAILABLE'));

    $job = pushJob(MobileDevice::factory()->create());
    assert($job->job instanceof FakeJob);
    $job->job->attempts = 3;
    runPushJob($job);

    $job->assertFailed();
    $job->assertNotReleased();
    Exceptions::assertReported(static fn (GoogleApiFailed $exception): bool => $exception->getCode() === 503);
});

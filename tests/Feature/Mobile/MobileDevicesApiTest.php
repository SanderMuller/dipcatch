<?php declare(strict_types=1);

use App\Actions\Mobile\RegisterDevice;
use App\Actions\Users\RevokeOAuthAccess;
use App\Livewire\Connections\ConnectionsPage;
use App\Models\MobileDevice;
use App\Models\User;
use Illuminate\Database\DeadlockException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Token;

use function Pest\Livewire\livewire;

/** Which phones get push alerts through the DipCatch app. */
beforeEach(function (): void {
    Cache::flush();
});

/**
 * @return array{push_token: string, platform: string, app_version: string}
 */
function mobileDevicePayload(string $pushToken = 'token-a', string $appVersion = '1.0.0'): array
{
    return ['push_token' => $pushToken, 'platform' => 'android', 'app_version' => $appVersion];
}

test('a phone registers, and registering again updates its one row', function (): void {
    $me = mobileUser();
    $installation = (string) Str::uuid();

    $this->putJson("/api/mobile/v1/devices/{$installation}", mobileDevicePayload())->assertNoContent();
    $this->travel(1)->days();
    $this->putJson('/api/mobile/v1/devices/' . Str::upper($installation), mobileDevicePayload('token-b', '1.1.0'))->assertNoContent();

    $device = MobileDevice::query()->sole();

    expect($device->id)->toBe($installation)
        ->and($device->user_id)->toBe($me->id)
        ->and($device->push_token)->toBe('token-b')
        ->and($device->platform)->toBe('android')
        ->and($device->app_version)->toBe('1.1.0')
        ->and($device->last_seen_at->isToday())->toBeTrue()
        ->and($device->toArray())->not->toHaveKey('push_token');
});

test('a phone that signs in to another account leaves the old one', function (): void {
    $before = User::factory()->create();
    $device = MobileDevice::factory()->for($before)->create();
    $me = mobileUser();

    $this->putJson("/api/mobile/v1/devices/{$device->id}", mobileDevicePayload())->assertNoContent();

    expect($before->mobileDevices()->count())->toBe(0)
        ->and($me->mobileDevices()->pluck('id')->all())->toBe([$device->id]);
});

test('a token that comes back under a new installation leaves the old row', function (): void {
    $old = MobileDevice::factory()->create(['push_token' => 'token-a']);
    $me = mobileUser();
    $installation = (string) Str::uuid();

    $this->putJson("/api/mobile/v1/devices/{$installation}", mobileDevicePayload('token-a'))->assertNoContent();

    expect($old->fresh())->toBeNull()
        ->and($me->mobileDevices()->pluck('id')->all())->toBe([$installation]);
});

test('the eleventh phone replaces the one that was seen longest ago', function (): void {
    $me = mobileUser();
    $other = MobileDevice::factory()->create(['last_seen_at' => now()->subYear()]);
    $oldest = MobileDevice::factory()->for($me)->create(['last_seen_at' => now()->subDays(30)]);
    $kept = MobileDevice::factory()->for($me)->count(RegisterDevice::DEVICES_PER_USER - 1)->create(['last_seen_at' => now()]);
    $installation = (string) Str::uuid();

    $this->putJson("/api/mobile/v1/devices/{$installation}", mobileDevicePayload())->assertNoContent();

    expect($me->mobileDevices()->pluck('id')->all())->toEqualCanonicalizing([...$kept->modelKeys(), $installation])
        ->and($oldest->fresh())->toBeNull()
        ->and($other->fresh())->not->toBeNull();
});

test('a phone without the right details is refused', function (array $payload, string $field): void {
    mobileUser();

    $this->putJson('/api/mobile/v1/devices/' . Str::uuid(), $payload)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid_input')
        ->assertJsonStructure(['error' => ['details' => ['fields' => [$field]]]]);

    expect(MobileDevice::query()->count())->toBe(0);
})->with([
    'no token' => [['platform' => 'android', 'app_version' => '1.0.0'], 'push_token'],
    'another platform' => [['push_token' => 'token-a', 'platform' => 'windows', 'app_version' => '1.0.0'], 'platform'],
    'no version' => [['push_token' => 'token-a', 'platform' => 'android'], 'app_version'],
]);

test('a malformed installation id is no route', function (): void {
    mobileUser();

    $this->putJson('/api/mobile/v1/devices/phone', mobileDevicePayload())->assertNotFound();
    $this->deleteJson('/api/mobile/v1/devices/phone')->assertNotFound();
});

test('turning alerts off removes this phone only, and never someone else\'s', function (): void {
    $me = mobileUser();
    [$phone, $tablet] = MobileDevice::factory()->for($me)->count(2)->create()->all();
    $foreign = MobileDevice::factory()->create();

    $this->deleteJson("/api/mobile/v1/devices/{$phone->id}")->assertNoContent();
    $this->deleteJson("/api/mobile/v1/devices/{$phone->id}")->assertNoContent();
    $this->deleteJson("/api/mobile/v1/devices/{$foreign->id}")->assertNoContent();

    expect($me->mobileDevices()->pluck('id')->all())->toBe([$tablet->id])
        ->and($foreign->fresh())->not->toBeNull();
});

test('a database error while registering is reported without the push token', function (): void {
    Exceptions::fake();
    mobileUser();
    // Inside the test's own transaction, so the table comes back.
    Schema::table('mobile_devices', static fn ($table) => $table->dropColumn('app_version'));

    $this->putJson('/api/mobile/v1/devices/' . Str::uuid(), mobileDevicePayload('secret-token'))
        ->assertServiceUnavailable()
        ->assertJsonPath('error.code', 'try_again_later');

    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(static fn (RuntimeException $exception): bool => ! str_contains((string) $exception, 'secret-token'));
});

test('a deadlock while registering is reported without the push token too', function (): void {
    Exceptions::fake();
    mobileUser();
    MobileDevice::creating(static fn (): never => throw new DeadlockException('SQLSTATE[40P01] secret-token'));

    $this->putJson('/api/mobile/v1/devices/' . Str::uuid(), mobileDevicePayload('secret-token'))->assertServiceUnavailable();

    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(static fn (RuntimeException $exception): bool => ! str_contains((string) $exception, 'secret-token'));
});

test('ending all access takes the phones of that account only', function (): void {
    $me = User::factory()->create();
    MobileDevice::factory()->for($me)->count(2)->create();
    $foreign = MobileDevice::factory()->create();

    resolve(RevokeOAuthAccess::class)($me);

    expect(MobileDevice::query()->pluck('id')->all())->toBe([$foreign->id]);
});

test('deleting the account takes its phones', function (): void {
    $me = mobileUser();
    MobileDevice::factory()->for($me)->create();

    $this->deleteJson('/api/mobile/v1/account', ['email' => $me->email])->assertNoContent();

    expect(MobileDevice::query()->count())->toBe(0);
});

test('disconnecting the app on the connections page takes its phones, disconnecting another app does not', function (bool $isTheApp, int $left): void {
    $me = User::factory()->create();
    MobileDevice::factory()->for($me)->create();
    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('A client', ['https://client.example/callback'], confidential: false);
    config()->set('dipcatch.mobile.oauth_client_id', $isTheApp ? $client->id : (string) Str::uuid());
    $id = (string) Str::uuid();
    Token::query()->forceCreate(['id' => $id, 'user_id' => $me->id, 'client_id' => $client->id, 'scopes' => [], 'revoked' => false, 'expires_at' => now()->addDay()]);

    $this->actingAs($me);
    livewire(ConnectionsPage::class)->call('revoke', $id);

    expect($me->mobileDevices()->count())->toBe($left)
        ->and(DB::table('oauth_access_tokens')->where('id', $id)->value('revoked'))->toBeTrue();
})->with(['the app' => [true, 0], 'another app' => [false, 1]]);

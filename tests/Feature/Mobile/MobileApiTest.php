<?php declare(strict_types=1);

use App\Enums\ExtensionErrorCode;
use App\Http\Extension\ExtensionScope;
use App\Http\Middleware\RequireSupportedApp;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Laravel\Passport\Passport;

beforeEach(function (): void {
    Cache::flush();
});

test('me gives the account, its limits and the history ranges', function (): void {
    Config::set('site.contact_email', 'help@example.test');
    $me = mobileUser(User::factory()->create(['timezone' => 'Europe/Amsterdam', 'notify_via_filament' => true]));
    Product::factory()->for($me)->create();
    Product::factory()->create();

    $this->getJson('/api/mobile/v1/me')->assertOk()->assertExactJson([
        'name' => $me->name,
        'email' => $me->email,
        'timezone' => 'Europe/Amsterdam',
        'plan' => 'free',
        'store_alerts' => true,
        'limits' => [
            'products_used' => 1,
            'products_max' => Config::integer('plans.free.max_products'),
            'shops_per_product' => Config::integer('plans.free.max_shops_per_product'),
        ],
        'history_ranges' => [
            ['key' => '30', 'label' => 'Last 30 days', 'available' => true],
            ['key' => '90', 'label' => 'Last 90 days', 'available' => true],
            ['key' => '365', 'label' => 'Last 365 days', 'available' => false],
            ['key' => 'all', 'label' => 'All time', 'available' => false],
        ],
        'support_email' => 'help@example.test',
        'billing' => [
            'can_buy' => false,
            'product' => null,
            'base_plans' => null,
            'play_account_id' => null,
            'trial_days' => null,
            'manage_in_play' => false,
            'pro' => ['products_max' => 250, 'check_hours' => 6, 'history_days' => 365],
            'status' => ['kind' => 'free', 'date' => null, 'renews' => false],
        ],
    ]);
});

test('me gives no address for help when none is set', function (): void {
    Config::set('site.contact_email', '');
    mobileUser();

    $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonPath('support_email', null);
});

test('the list of alerts can be turned on and off', function (): void {
    $me = mobileUser(User::factory()->create(['notify_via_filament' => false]));

    $this->patchJson('/api/mobile/v1/me', ['store_alerts' => true])->assertOk()->assertJsonPath('store_alerts', true);
    expect($me->fresh()?->notify_via_filament)->toBeTrue();

    $this->patchJson('/api/mobile/v1/me', ['store_alerts' => false])->assertOk()->assertJsonPath('store_alerts', false);
    expect($me->fresh()?->notify_via_filament)->toBeFalse();
});

test('an invalid value is refused in the shared error shape', function (): void {
    mobileUser();

    $this->patchJson('/api/mobile/v1/me', ['store_alerts' => 'maybe'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid_input')
        ->assertJsonStructure(['error' => ['message', 'actions', 'details' => ['fields' => ['store_alerts']]]]);
});

test('a request without a token is unauthenticated, in the phones language', function (): void {
    $this->getJson('/api/mobile/v1/me', ['Accept-Language' => 'nl-NL,nl;q=0.9,en;q=0.8'])
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated')
        ->assertJsonPath('error.message', __('Sign in to DipCatch to track this page.', locale: 'nl'));
});

test('a token with another scope is refused', function (string $scope): void {
    Passport::actingAs(User::factory()->create(), [$scope]);

    $this->getJson('/api/mobile/v1/me')->assertForbidden()->assertJsonPath('error.code', 'missing_scope');
})->with([ExtensionScope::NAME, 'mcp:use']);

test('an unverified account is told to verify its address', function (): void {
    mobileUser(User::factory()->unverified()->create());

    $this->getJson('/api/mobile/v1/me')->assertForbidden()->assertJsonPath('error.code', 'verify_email');
});

test('the mobile api is rate limited per user', function (): void {
    mobileUser();

    for ($call = 1; $call <= 120; $call++) {
        $this->getJson('/api/mobile/v1/me')->assertOk();
    }

    $this->getJson('/api/mobile/v1/me')->assertTooManyRequests()->assertJsonPath('error.code', 'rate_limited')->assertHeader('Retry-After');

    mobileUser();
    $this->getJson('/api/mobile/v1/me')->assertOk();
});

test('an app below the minimum version is told to update', function (): void {
    mobileUser();
    Config::set('dipcatch.mobile.minimum_version_code', 27);

    $this->getJson('/api/mobile/v1/me', [RequireSupportedApp::HEADER => 'android/1.3.0/26'])
        ->assertStatus(426)
        ->assertJsonPath('error.code', 'app_outdated');
});

test('a current version, or a request that does not say, passes', function (?string $header): void {
    mobileUser();
    Config::set('dipcatch.mobile.minimum_version_code', 27);

    $this->getJson('/api/mobile/v1/me', $header === null ? [] : [RequireSupportedApp::HEADER => $header])->assertOk();
})->with([
    'at the minimum' => 'android/1.4.0/27',
    'above it' => 'android/2.0.0/140',
    'no header' => null,
    'no version code' => 'android/1.3.0',
    'not a number' => 'android/1.3.0/old',
]);

test('answers follow the language of the phone and leave the next request alone', function (string $header, string $label): void {
    mobileUser();

    $this->getJson('/api/mobile/v1/me', ['Accept-Language' => $header])
        ->assertOk()
        ->assertJsonPath('history_ranges.0.label', $label);

    expect(App::getLocale())->toBe('en');
})->with([
    'Dutch' => ['nl-NL,nl;q=0.9,en;q=0.8', 'Laatste 30 dagen'],
    'Flemish' => ['nl-BE', 'Laatste 30 dagen'],
    'English first' => ['en-GB,nl;q=0.5', 'Last 30 days'],
    'a language DipCatch does not speak' => ['de-DE', 'Last 30 days'],
]);

test('every refusal has a Dutch text', function (ExtensionErrorCode $code): void {
    $english = $code->message();
    App::setLocale('nl');

    expect($code->message())->not->toBe($english);
})->with(ExtensionErrorCode::cases());

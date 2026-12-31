<?php declare(strict_types=1);

use App\Http\Controllers\Settings\NotificationPreferenceController;
use App\Models\User;
use App\Notifications\TestNotification;
use App\Services\ShopDiscovery\ShoppersCountry;
use App\Support\IanaTimezones;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

test('the page has the current preferences, and the key a push subscription needs', function (): void {
    config()->set('webpush.vapid.public_key', 'the-public-key');
    config()->set('webpush.vapid.private_key', 'the-private-key');

    $page = $this->actingAs(User::factory()->create([
        'notify_via_email' => false,
        'notify_via_filament' => true,
        'notify_via_push' => false,
    ]))->get(route('notifications.edit'));

    $page->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('settings/notifications')
        ->where('preferences', ['notify_via_email' => false, 'notify_via_filament' => true, 'notify_via_push' => false])
        ->where('vapidPublicKey', 'the-public-key'));

    expect((string) $page->getContent())->not->toContain('the-private-key');
});

test('save persists the channel toggles', function (): void {
    $user = User::factory()->create([
        'notify_via_email' => true,
        'notify_via_filament' => true,
        'notify_via_push' => false,
    ]);

    $this->actingAs($user)
        ->patch(route('notifications.update'), ['notify_via_email' => false, 'notify_via_filament' => false, 'notify_via_push' => true])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['variant' => 'success', 'text' => 'Saved.']);

    $user->refresh();
    expect($user->notify_via_email)->toBeFalse()
        ->and($user->notify_via_filament)->toBeFalse()
        ->and($user->notify_via_push)->toBeTrue();
});

test('test notifications go to the current user, and only so often', function (): void {
    Notification::fake();

    $user = User::factory()->create(['notify_via_email' => true]);
    $this->actingAs($user);

    for ($attempt = 1; $attempt <= NotificationPreferenceController::TESTS_PER_HOUR; $attempt++) {
        $this->post(route('notifications.test'))->assertInertiaFlash('toast.variant', 'success');
    }

    $this->post(route('notifications.test'))->assertInertiaFlash('toast.variant', 'danger');

    Notification::assertSentToTimes($user, TestNotification::class, NotificationPreferenceController::TESTS_PER_HOUR);
});

test('the regional settings live on the profile page and save there', function (): void {
    $user = User::factory()->create(['default_currency' => 'EUR', 'timezone' => 'Europe/Amsterdam']);
    $this->actingAs($user);

    $this->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('settings/profile')
            ->where('regional.default_currency', 'EUR')
            ->where('regional.timezone', 'Europe/Amsterdam'));

    $this->patch(route('profile.regional'), ['default_currency' => 'GBP', 'timezone' => 'Europe/London', 'country' => 'gb'])
        ->assertSessionHasNoErrors();

    $user->refresh();
    expect($user->default_currency)->toBe('GBP')
        ->and($user->timezone)->toBe('Europe/London')
        ->and($user->timezone_detected_at)->not->toBeNull();
});

test('the old notifications address sends people to the settings tab', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get('/app/notifications')->assertRedirect('/settings/notifications');
    $this->get(route('notifications.edit'))->assertOk();
});

test('every settings page says whether the product features tab shows', function (string $page): void {
    $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => now()->getTimestamp()]);

    config()->set('services.typesafe.key', '');
    $this->get(route($page))->assertInertia(fn (AssertableInertia $inertia): AssertableInertia => $inertia->where('hasProductFeatures', false));

    config()->set('services.typesafe.key', 'test-key');
    $this->get(route($page))->assertInertia(fn (AssertableInertia $inertia): AssertableInertia => $inertia->where('hasProductFeatures', true));
})->with(['profile.edit', 'notifications.edit', 'product-features.edit', 'security.edit', 'appearance.edit']);

test('the default currency must be a real currency code', function (): void {
    $user = User::factory()->create(['default_currency' => 'EUR']);
    $this->actingAs($user);
    $rest = ['timezone' => 'Europe/Amsterdam', 'country' => 'nl'];

    $this->patch(route('profile.regional'), ['default_currency' => 'EURO', ...$rest])->assertSessionHasErrors('default_currency');
    $this->patch(route('profile.regional'), ['default_currency' => ' gbp', ...$rest])->assertSessionHasNoErrors();

    expect($user->refresh()->default_currency)->toBe('GBP');
});

test('regional settings show the country from the timezone, and keep a country the user picks', function (): void {
    $user = User::factory()->create(['timezone' => 'Europe/Paris', 'country' => null]);
    $this->actingAs($user);
    $rest = ['timezone' => 'Europe/Paris', 'default_currency' => 'EUR'];

    $this->get(route('profile.edit'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('regional.country', 'fr'));
    $this->patch(route('profile.regional'), ['country' => 'be', ...$rest])->assertSessionHasNoErrors();
    expect($user->refresh()->country)->toBe('be');

    $this->patch(route('profile.regional'), ['country' => 'xx', ...$rest])->assertSessionHasErrors('country');
    expect($user->refresh()->country)->toBe('be');
});

test('regional settings list every timezone and country', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('profile.edit'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('timezones', IanaTimezones::identifiers())
            ->has('countries', count(ShoppersCountry::options()))
            ->where('countries', fn (Collection $countries): bool => $countries->contains(['value' => 'be', 'label' => 'Belgium'])));
});

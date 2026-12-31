<?php declare(strict_types=1);

use App\Models\User;
use App\Notifications\TestNotification;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

it('offers no upgrade while the shop is shut', function (): void {
    $this->actingAs(User::factory()->create());

    // BillingGate is closed without Stripe configuration, so there is nothing
    // to sell, but the page still says what the plan is.
    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.isPro', false)
        ->where('billing.comparison', null));
});

it('offers the trial to an account that qualifies once Stripe exists', function (): void {
    configureStripe();

    $this->actingAs(User::factory()->create());

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.comparison.trialDays', 14));
});

it('does not offer checkout to a blocked account but still reaches the portal', function (): void {
    configureStripe();

    // A lost chargeback drops the account to Free while Stripe may still be
    // billing it: hiding the portal would leave someone paying with no way out.
    $user = User::factory()->create([
        'billing_blocked_at' => now(),
        'stripe_id' => 'cus_blocked',
    ]);

    $this->actingAs($user);

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.notice', ['blocked'])
        ->where('billing.portalUrl', route('billing.portal'))
        ->where('billing.comparison', null));
});

it('shows a pro account no limits', function (): void {
    $user = User::factory()->create();
    subscribeUser($user);

    $this->actingAs($user);

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.isPro', true)
        ->where('billing.usage.shops', null));
});

it('round-trips notification preferences, and the timezone on the profile page', function (): void {
    $user = User::factory()->create([
        'notify_via_email' => false,
        'notify_via_filament' => false,
        'timezone_detected_at' => null,
    ]);

    $this->actingAs($user);

    $this->patch(route('notifications.update'), ['notify_via_email' => true, 'notify_via_filament' => true, 'notify_via_push' => false]);
    $this->patch(route('profile.regional'), ['timezone' => 'Europe/Berlin', 'country' => 'de', 'default_currency' => 'EUR']);

    $fresh = $user->fresh();

    expect($fresh?->notify_via_email)->toBeTrue()
        ->and($fresh?->notify_via_filament)->toBeTrue()
        ->and($fresh?->timezone)->toBe('Europe/Berlin')
        // An explicit save is the strongest signal of intent, so auto-detection
        // must never overwrite it afterwards.
        ->and($fresh?->timezone_detected_at)->not->toBeNull();
});

it('refuses an invalid timezone rather than storing it', function (): void {
    $user = User::factory()->create(['timezone' => 'Europe/Amsterdam']);

    $this->actingAs($user);

    $this->patch(route('profile.regional'), ['timezone' => 'Mars/Olympus_Mons', 'country' => 'nl', 'default_currency' => 'EUR'])
        ->assertSessionHasNoErrors();

    expect($user->fresh()?->timezone)->toBe('Europe/Amsterdam');
});

it('sends a test notification on request', function (): void {
    Notification::fake();

    $user = User::factory()->create();

    $this->actingAs($user);

    // A saved toggle proves nothing about delivery; this does.
    $this->post(route('notifications.test'));

    Notification::assertSentTo($user, TestNotification::class);
});

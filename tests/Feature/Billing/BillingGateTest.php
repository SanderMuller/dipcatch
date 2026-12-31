<?php declare(strict_types=1);

use App\Billing\BillingGate;
use App\Filament\Admin\Resources\Disputes\DisputeResource;
use App\Filament\Admin\Resources\Subscribers\SubscriberResource;
use App\Filament\Admin\Widgets\RevenueOverviewWidget;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

it('keeps the shop shut until every Stripe setting is present', function (string $missing): void {
    configureStripe();
    config()->set($missing);

    expect(BillingGate::isOpen())->toBeFalse();
})->with([
    'cashier.key',
    'cashier.secret',
    'cashier.webhook.secret',
    'plans.stripe.pro_price_id',
]);

it('opens the shop once Stripe is fully configured', function (): void {
    configureStripe();

    expect(BillingGate::isOpen())->toBeTrue()
        ->and(BillingGate::missing())->toBeEmpty();
});

it('stays shut when the switch says so, however complete Stripe is', function (): void {
    configureStripe();
    config()->set('plans.enabled', false);

    expect(BillingGate::isOpen())->toBeFalse()
        // Still worth telling the owner that Stripe itself is ready.
        ->and(BillingGate::isConfigured())->toBeTrue()
        ->and(BillingGate::missing())->toBeEmpty();
});

it('names what is missing', function (): void {
    config()->set('cashier.key');
    config()->set('cashier.secret');
    config()->set('cashier.webhook.secret');
    config()->set('plans.stripe.pro_price_id');

    expect(BillingGate::missing())->toBe([
        'STRIPE_KEY',
        'STRIPE_SECRET',
        'STRIPE_WEBHOOK_SECRET',
        'STRIPE_PRICE_PRO_MONTHLY',
    ]);
});

it('offers no upgrade on the billing page while the shop is shut', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.notOnSale', true)
        // Nor does it advertise what cannot be bought.
        ->where('billing.comparison', null));
});

it('offers the upgrade once the shop opens', function (): void {
    configureStripe();

    $user = User::factory()->create();
    $this->actingAs($user);

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.notOnSale', false)
        ->where('billing.comparison.trialDays', 14)
        ->where('billing.comparison.checkoutUrl', route('billing.checkout')));
});

it('refuses checkout while the shop is shut', function (): void {
    // A price on its own is not enough to sell: a payment with no webhook
    // secret would never become a subscription.
    configureStripe();
    config()->set('cashier.webhook.secret');

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/billing/checkout')
        ->assertRedirect('/app/billing')
        // The gate's own message, not merely a redirect: without the gate the
        // Stripe call would fail and land the customer in the same place.
        ->assertInertiaFlash('toast', [
            'variant' => 'danger',
            'heading' => 'Billing unavailable',
            'text' => 'Pro is not on sale yet.',
            'persistent' => true,
        ]);

    expect($user->fresh()?->stripe_checkout_session_id)->toBeNull();
});

it('lets an account Stripe already bills reach the portal while blocked', function (): void {
    // A lost chargeback drops the plan to Free while Stripe keeps billing.
    // Losing the portal there would leave someone paying with no way out.
    $user = User::factory()->create([
        'stripe_id' => 'cus_blocked',
        'billing_blocked_at' => now(),
    ]);
    subscribeUser($user);

    $this->actingAs($user);

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.portalUrl', route('billing.portal'))
        ->where('billing.comparison', null));
});

it('says coming soon on the public pricing page', function (): void {
    $this->get('/pricing')
        ->assertOk()
        ->assertSee('Coming soon')
        ->assertDontSee('Start with Pro')
        // The free plan is real and still sells itself.
        ->assertSee('20 products');
});

it('hides the admin billing screens until Stripe exists', function (): void {
    expect(SubscriberResource::shouldRegisterNavigation())->toBeFalse()
        ->and(DisputeResource::shouldRegisterNavigation())->toBeFalse()
        ->and(RevenueOverviewWidget::canView())->toBeFalse();

    configureStripe();

    expect(SubscriberResource::shouldRegisterNavigation())->toBeTrue()
        ->and(DisputeResource::shouldRegisterNavigation())->toBeTrue()
        ->and(RevenueOverviewWidget::canView())->toBeTrue();
});

it('leaves a hand-granted trial working with the shop shut', function (): void {
    // The gate is about selling, not about entitlements.
    $user = User::factory()->create(['trial_ends_at' => now()->addDays(30)]);

    expect(BillingGate::isOpen())->toBeFalse()
        ->and($user->isPro())->toBeTrue();
});

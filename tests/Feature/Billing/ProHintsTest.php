<?php declare(strict_types=1);

use App\Billing\PlanComparison;
use App\Billing\ProPitch;
use App\Models\Product;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;

it('pitches Pro to a free account and never to a Pro account or a guest', function (): void {
    configureStripe();

    $free = User::factory()->create();
    $pro = User::factory()->create();
    subscribeUser($pro);

    expect(ProPitch::for($free))->canBuy->toBeTrue()
        ->and(ProPitch::for($pro))->toBeNull()
        ->and(ProPitch::for(user: null))->toBeNull();
});

it('keeps a selling hint away while Pro cannot be bought, but still explains a limit', function (): void {
    $user = User::factory()->create();
    Product::factory()->count(18)->create(['user_id' => $user->id]);
    $product = Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('alerts.recheckHint', null));
    // The hint's link to the Pro page needs `canBuy`.
    expect(productList()->inertiaProps('productLimitHint'))->not->toBeNull()
        ->and(productList()->inertiaProps('proPitch.canBuy'))->toBeFalse();
});

it('says how often each plan checks, to a free account only', function (): void {
    configureStripe();

    $free = User::factory()->create();
    $this->actingAs($free);

    openProductPage(Product::factory()->create(['user_id' => $free->id]))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('alerts.recheckHint', 'Your plan checks each shop every 24 hours. Pro checks every 6 hours, so a short deal reaches you sooner.'));

    $pro = User::factory()->create();
    subscribeUser($pro);
    $this->actingAs($pro);

    openProductPage(Product::factory()->create(['user_id' => $pro->id]))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        // Every other Pro hint on the page reads this one.
        ->where('proPitch', null)
        ->where('alerts.recheckHint', null));
});

it('warns a free account three products before its limit, and at it', function (int $products, ?string $says): void {
    configureStripe();

    $user = User::factory()->create();
    Product::factory()->count($products)->create(['user_id' => $user->id]);
    $this->actingAs($user);

    expect(productList()->inertiaProps('productLimitHint'))->toBe($says);
})->with([
    'far from it' => [16, null],
    'three left' => [17, 'You follow 17 of the 20 products your plan allows. Pro follows up to 250.'],
    'at it' => [20, 'You follow all 20 products your plan allows. Pro follows up to 250.'],
    'over it, after leaving Pro' => [24, 'You follow 24 products. Your plan allows 20, so you cannot add more. Pro follows up to 250.'],
]);

it('gives the header its Pro link for a free account only, while Pro can be bought', function (): void {
    configureStripe();

    $free = User::factory()->create();
    $this->actingAs($free)->get(route('app.dashboard'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('proPitch.canBuy', true));

    $pro = User::factory()->create();
    subscribeUser($pro);
    $this->actingAs($pro)->get(route('app.dashboard'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('proPitch', null));
});

it('lands a free account on the Pro page, with checkout one click away', function (): void {
    configureStripe();

    $this->actingAs(User::factory()->create())
        ->get(route('app.pro'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('pro')
            ->where('comparison.checkoutUrl', route('billing.checkout'))
            ->where('comparison.trialDays', 14)
            ->where('comparison.sections', PlanComparison::sections()));
});

it('sends a Pro account from the Pro page to its billing page', function (): void {
    $pro = User::factory()->create();
    subscribeUser($pro);

    $this->actingAs($pro)->get(route('app.pro'))->assertRedirect(route('app.billing'));
});

it('sells nothing on the Pro page while Pro cannot be bought', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('app.pro'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('pro')
            ->where('comparison.checkoutUrl', null)
            ->where('comparison.yearlyCheckoutUrl', null)
            ->where('comparison.trialDays', null));
});

it('offers no Pro button to an account checkout would refuse', function (): void {
    configureStripe();

    $blocked = User::factory()->create(['billing_blocked_at' => now()]);

    expect(ProPitch::for($blocked))->canBuy->toBeFalse();
});

it('promises no free trial to a former subscriber', function (): void {
    configureStripe();
    config()->set('cashier.trial_days', 14);

    $former = User::factory()->create();
    subscribeUser($former, 'canceled', endsAt: CarbonImmutable::now()->subMonth());

    expect(ProPitch::for($former))->offersTrial->toBeFalse();

    $this->actingAs($former)->get(route('app.pro'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('comparison.trialDays', null));
    $this->actingAs($former)->get(route('pricing'))->assertOk()->assertDontSee('days free');
});

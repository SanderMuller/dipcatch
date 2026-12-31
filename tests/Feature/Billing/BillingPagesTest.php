<?php declare(strict_types=1);

use App\Billing\ChargeOwnerResolver;
use App\Billing\PlanComparison;
use App\Billing\ProPrice;
use App\Filament\Admin\Resources\Disputes\Pages\ListDisputes;
use App\Filament\Admin\Resources\Subscribers\Pages\ListSubscribers;
use App\Filament\Admin\Widgets\RevenueOverviewWidget;
use App\Models\Product;
use App\Models\StripeDispute;
use App\Models\StripePayment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Inertia\Testing\AssertableInertia;
use Stripe\StripeClient;

use function Pest\Livewire\livewire;

it('shows a free account its usage and the upgrade route', function (): void {
    configureStripe();

    $user = User::factory()->create();
    Product::factory()->count(3)->create(['user_id' => $user->id]);

    $this->actingAs($user);

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.isPro', false)
        ->where('billing.usage.products.count', 3)
        ->where('billing.usage.products.max', 20)
        ->where('billing.usage.products.note', '17 places left')
        ->where('billing.comparison.trialDays', 14));
});

it('offers a pro account the stripe portal instead of checkout', function (): void {
    $user = User::factory()->create();
    subscribeUser($user);

    $this->actingAs($user);

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.portalUrl', route('billing.portal'))
        ->where('billing.comparison', null));
});

it('warns a past due account, keeps its Pro, and does not threaten its data', function (): void {
    $user = User::factory()->create();
    subscribeUser($user, 'past_due');

    $this->actingAs($user);

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.notice', ['past-due'])
        ->where('billing.portalUrl', route('billing.portal'))
        // The banner says "keep Pro", so the plan must still read Pro.
        ->where('billing.isPro', true));
});

it('does not print trial copy beside a Free badge', function (): void {
    // An expired subscription can still carry a future `trial_ends_at`.
    // `plan()` reads Free there, so the card must not also claim a running
    // trial — the two lines sit next to each other in the same header.
    $user = User::factory()->create();
    subscribeUser(
        $user,
        'canceled',
        endsAt: CarbonImmutable::now()->subDay(),
        trialEndsAt: CarbonImmutable::now()->addDays(10),
    );

    $this->actingAs($user);

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.isPro', false)
        ->where('billing.status', 'Free for 20 products at up to 4 shops each'));
});

it('does not print cancelling copy beside a Free badge', function (): void {
    // Stripe never collected a first payment, so the grace period on the row
    // grants nothing.
    $user = User::factory()->create();
    subscribeUser($user, 'incomplete', endsAt: CarbonImmutable::now()->addDays(10));

    $this->actingAs($user);

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.isPro', false)
        ->where('billing.status', 'Free for 20 products at up to 4 shops each'));
});

it('describes the live subscription, not a newer abandoned checkout above it', function (string $status, ?int $endsInDays, ?int $trialEndsInDays, string $copy): void {
    $this->freezeTime();
    $user = User::factory()->create();

    $live = subscribeUser(
        $user,
        $status,
        endsAt: $endsInDays === null ? null : CarbonImmutable::now()->addDays($endsInDays),
        trialEndsAt: $trialEndsInDays === null ? null : CarbonImmutable::now()->addDays($trialEndsInDays),
    );
    $live->forceFill(['created_at' => CarbonImmutable::now()->subMonth()])->save();

    subscribeUser($user, 'incomplete');

    $this->actingAs($user);

    // The date must come from the live row too, not from the one above it.
    $days = $endsInDays ?? $trialEndsInDays;
    $date = $days === null ? '' : CarbonImmutable::now()->addDays($days)->timezone($user->timezone ?: 'Europe/Amsterdam')->isoFormat('D MMMM YYYY');

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('billing.isPro', true)
        ->where('billing.status', $copy . $date));
})->with([
    'past due' => ['past_due', null, null, '€4.99 per month'],
    'trialing' => ['trialing', null, 10, 'Trial ends '],
    'cancelling' => ['active', 10, null, 'Cancelled. Pro runs until '],
]);

it('describes the live subscription even when the abandoned checkout above it carries a trial', function (): void {
    $user = User::factory()->create();

    subscribeUser($user)->forceFill(['created_at' => CarbonImmutable::now()->subMonth()])->save();
    subscribeUser($user, 'incomplete', trialEndsAt: CarbonImmutable::now()->addDays(10));

    $this->actingAs($user);

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.status', ProPrice::label() . ' per month'));
});

it('says why pro is off after a lost chargeback, and offers no way to buy again', function (): void {
    configureStripe();

    $user = User::factory()->create(['billing_blocked_at' => now()]);
    subscribeUser($user);

    $this->actingAs($user);

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.notice', ['blocked'])
        ->where('billing.isPro', false)
        ->where('billing.comparison', null)
        ->where('billing.notOnSale', false));
});

it('does not promise a trial to a former subscriber', function (): void {
    configureStripe();

    $user = User::factory()->create();
    subscribeUser($user, 'canceled', endsAt: CarbonImmutable::now()->subDay());

    $this->actingAs($user);

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.comparison.checkoutUrl', route('billing.checkout'))
        ->where('billing.comparison.trialDays', null));
});

it('serves the public pricing page to a guest', function (): void {
    $this->get('/pricing')
        ->assertOk()
        ->assertSee('Shops per product')
        ->assertSee('Unlimited')
        ->assertSee('Automatic categories')
        ->assertSee('12× more')
        ->assertSeeInOrder(['Products', '20', '250'])
        ->assertDontSee('no limit on how much you track');
});

it('includes the target price per kilo on both plans', function (): void {
    $this->get('/pricing')
        ->assertOk()
        ->assertSeeInOrder(['Target price per kilo', 'Any shop, any pack, at the price you set.', 'Included', 'Included', 'Price history']);
});

it('lists the same rows on the billing page as on the pricing page', function (): void {
    configureStripe();
    $this->actingAs(User::factory()->create());

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('billing.comparison.sections', PlanComparison::sections()));

    $rows = array_merge(...array_column(PlanComparison::sections(), 'rows'));
    $labels = array_column($rows, 'label');

    expect(array_find($rows, static fn (array $row): bool => $row['label'] === 'Target price per kilo'))->toMatchArray(['free' => true, 'pro' => true]);
    $this->get(route('pricing'))->assertOk()->assertSeeInOrder($labels);
});

it('promises Pro no more price history than the nightly prune keeps', function (): void {
    config()->set('plans.free.history_days', 90);
    config()->set('plans.pro.history_days');

    $this->get('/pricing')
        ->assertOk()
        ->assertSeeInOrder(['Price history', '90 days', '365 days'])
        ->assertSee('4× longer')
        ->assertDontSee('Everything, kept')
        ->assertDontSee('keeps every price');
});

it('links to the pricing page from the marketing site', function (): void {
    $this->get('/')->assertOk()->assertSee(route('pricing'));
});

it('shows the pricing page in Dutch', function (): void {
    $this->get('/nl/prijzen')
        ->assertOk()
        ->assertSee('Winkels per product')
        ->assertSee('Onbeperkt')
        ->assertSee('12× meer');
});

it('keeps the admin subscriber list away from a normal user', function (): void {
    $this->actingAs(User::factory()->create())
        ->get('/admin/subscribers')
        ->assertForbidden();
});

it('keeps the chargeback queue away from a normal user', function (): void {
    $this->actingAs(User::factory()->create())
        ->get('/admin/disputes')
        ->assertForbidden();
});

it('shows the owner each subscriber, their revenue and their disputes', function (): void {
    $admin = User::factory()->create(['is_admin' => true]);
    $customer = User::factory()->create(['stripe_id' => 'cus_1']);
    subscribeUser($customer);
    StripePayment::factory()->create(['user_id' => $customer->id, 'amount' => 499]);
    StripePayment::factory()->refund()->create(['user_id' => $customer->id, 'amount' => -100]);
    StripeDispute::factory()->create(['user_id' => $customer->id]);

    $this->actingAs($admin);
    Filament::setCurrentPanel('admin');

    livewire(ListSubscribers::class)
        ->assertCanSeeTableRecords([$customer])
        ->assertSee('Pro')
        // 499 paid minus a 100 refund, in euros.
        ->assertSee('3.99');
});

it('keeps a failed payment out of MRR and reports trial conversion', function (): void {
    configureStripe();

    $admin = User::factory()->create(['is_admin' => true]);

    // Two paying, one past due (entitled to Pro, but collecting nothing).
    subscribeUser(User::factory()->create());
    subscribeUser(User::factory()->create());
    subscribeUser(User::factory()->create(), 'past_due');

    // Two trials have run out: one stayed, one cancelled.
    subscribeUser(User::factory()->create(), 'active', trialEndsAt: CarbonImmutable::now()->subDays(3));
    subscribeUser(
        User::factory()->create(),
        'canceled',
        endsAt: CarbonImmutable::now()->subDay(),
        trialEndsAt: CarbonImmutable::now()->subDays(3),
    );

    $this->actingAs($admin);
    Filament::setCurrentPanel('admin');

    // Pinned rather than left to the configured default: this asserts the
    // arithmetic, and a price change must not read as a failing test.
    config()->set('plans.stripe.pro_amount', '4.99');

    livewire(RevenueOverviewWidget::class)
        // Three subscriptions are past their trial and not cancelled, but
        // the past-due one pays nothing: 3 x EUR 4.99, not 4.
        ->assertSee('14.97')
        ->assertSee('50%');
});

it('reads the subscriber list flat, not once per row', function (): void {
    $admin = User::factory()->create(['is_admin' => true]);

    foreach (range(1, 8) as $i) {
        $customer = User::factory()->create(['stripe_id' => 'cus_flat' . $i]);
        subscribeUser($customer);
        StripePayment::factory()->create(['user_id' => $customer->id, 'stripe_id' => 'in_flat' . $i]);
    }

    $this->actingAs($admin);
    Filament::setCurrentPanel('admin');

    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });

    livewire(ListSubscribers::class)->assertSee('Pro');

    // The plan badge and the renewal date read the subscription rows that
    // came with the page. Asking Stripe — or the database — per row would
    // put the admin table into the rate limiter.
    expect($queries)->toBeLessThanOrEqual(12);
});

it('leaves another currency out of the revenue figures', function (): void {
    $admin = User::factory()->create(['is_admin' => true]);
    $customer = User::factory()->create(['stripe_id' => 'cus_2']);
    StripePayment::factory()->create(['user_id' => $customer->id, 'amount' => 499, 'currency' => 'EUR']);
    // Cents of one currency do not add to cents of another.
    StripePayment::factory()->create(['user_id' => $customer->id, 'stripe_id' => 'in_usd', 'amount' => 10_000, 'currency' => 'USD']);

    $this->actingAs($admin);
    Filament::setCurrentPanel('admin');

    livewire(ListSubscribers::class)
        ->assertSee('4.99')
        ->assertDontSee('104.99');
});

it('lists open chargebacks and hides closed ones by default', function (): void {
    $admin = User::factory()->create(['is_admin' => true]);
    $open = StripeDispute::factory()->create();
    $closed = StripeDispute::factory()->lost()->create();

    $this->actingAs($admin);
    Filament::setCurrentPanel('admin');

    livewire(ListDisputes::class)
        ->assertCanSeeTableRecords([$open])
        ->assertCanNotSeeTableRecords([$closed]);
});

test('a comped account is not told it is being billed', function (): void {
    // isOnTrial() reads the subscription's trial, so before the comped branch
    // existed this page fell through to "€X per month" for an account that
    // pays nothing.
    $user = User::factory()->create(['comped_until' => CarbonImmutable::now()->addYear()]);

    $this->actingAs($user);

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.isPro', true)
        ->where('billing.status', 'Pro is on us, so there is nothing to pay'));
});

test('a comped account with no Stripe customer is offered no billing portal', function (): void {
    $user = User::factory()->create(['comped_until' => CarbonImmutable::now()->addYear()]);

    expect($user->stripe_id)->toBeNull();

    $this->actingAs($user);

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.portalUrl', null));
});

it('reports a billing portal that Stripe could not open', function (): void {
    Exceptions::fake();
    app()->bind(StripeClient::class, static fn (): never => throw new RuntimeException('Stripe is down'));

    $user = User::factory()->create(['stripe_id' => 'cus_down']);

    $this->actingAs($user)->get('/billing/portal')->assertRedirect();

    Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'Stripe is down');
});

it('reports a checkout that Stripe could not start', function (): void {
    configureStripe();
    Exceptions::fake();
    app()->bind(StripeClient::class, static fn (): never => throw new RuntimeException('Stripe is down'));

    $this->actingAs(User::factory()->create())->post('/billing/checkout')->assertRedirect();

    Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'Stripe is down');
});

it('reports a charge lookup that failed and finds no owner', function (): void {
    Exceptions::fake();
    app()->bind(StripeClient::class, static fn (): never => throw new RuntimeException('Stripe is down'));

    expect(new ChargeOwnerResolver()->forCharge('ch_down'))->toBeNull();

    Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'Stripe is down');
});

it('tells a free account at its product limit how far Pro goes', function (): void {
    configureStripe();

    $user = User::factory()->create();
    Product::factory()->count(20)->create(['user_id' => $user->id]);

    $this->actingAs($user);

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.usage.products.note', 'Full. Pro holds up to 250.')
        ->where('billing.usage.products.usedPercent', 100)
        ->where('billing.comparison.sections', PlanComparison::sections()));
});

it('shows a pro account which opt-in AI help it has switched on', function (): void {
    config()->set('services.typesafe.key', 'test-key');
    $user = User::factory()->create(['auto_categories' => true, 'shop_checks' => false]);
    subscribeUser($user);

    $this->actingAs($user);

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.comparison', null)
        ->where('billing.aiHelp.0.label', 'Automatic categories')
        ->where('billing.aiHelp.0.on', true)
        ->where('billing.aiHelp.1.label', 'Same-product check')
        ->where('billing.aiHelp.1.on', false));
});

it('shows a blocked account neither what Pro adds nor the AI help it cannot use', function (): void {
    configureStripe();

    $this->actingAs(User::factory()->create(['billing_blocked_at' => now(), 'auto_categories' => true]));

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.comparison', null)
        ->where('billing.aiHelp', null));
});

it('says nothing about AI help while the AI provider is not set up', function (): void {
    config()->set('services.typesafe.key', '');
    $user = User::factory()->create(['auto_categories' => true]);
    subscribeUser($user);

    $this->actingAs($user);

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.isPro', true)
        ->where('billing.aiHelp', null));
});

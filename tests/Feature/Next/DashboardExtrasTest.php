<?php declare(strict_types=1);

use App\Charts\SavingsByMonthSeries;
use App\Models\PriceDropEvent;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Notifications\PriceDropNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

it('sums the savings per month and per currency, without converting', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id]);

    foreach ([['EUR', '2.50'], ['EUR', '1.25'], ['USD', '10.00']] as [$currency, $amount]) {
        PriceDropEvent::factory()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'currency' => $currency,
            'drop_abs' => $amount,
            'fired_at' => CarbonImmutable::now()->startOfMonth()->addDays(2),
        ]);
    }

    $data = new SavingsByMonthSeries($user)->data();

    expect($data['labels'])->toHaveCount(12)
        ->and($data['datasets'])->toHaveCount(2);

    $byCurrency = collect($data['datasets'])->keyBy('currency');

    expect($byCurrency)->toHaveKeys(['EUR', 'USD']);

    $euro = $byCurrency->get('EUR', ['data' => []])['data'];
    $dollar = $byCurrency->get('USD', ['data' => []])['data'];

    // This month is the last column. Euros and dollars stay apart.
    expect(end($euro))->toBe(3.75)
        ->and(end($dollar))->toBe(10.0);
});

it('leaves months with no alerts at zero rather than skipping them', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id]);

    PriceDropEvent::factory()->create([
        'user_id' => $user->id,
        'product_id' => $product->id,
        'currency' => 'EUR',
        'drop_abs' => '4.00',
        'fired_at' => CarbonImmutable::now()->startOfMonth()->subMonths(2)->addDay(),
    ]);

    $data = new SavingsByMonthSeries($user)->data();
    $row = $data['datasets'][0]['data'];

    expect($row)->toHaveCount(12)
        ->and($row[9])->toBe(4.0)
        ->and($row[11])->toBe(0.0);
});

it('counts only this accounts drops', function (): void {
    $user = User::factory()->create();
    $stranger = Product::factory()->create();

    PriceDropEvent::factory()->create([
        'user_id' => $stranger->user_id,
        'product_id' => $stranger->id,
        'currency' => 'EUR',
        'drop_abs' => '99.00',
        'fired_at' => CarbonImmutable::now(),
    ]);

    expect(new SavingsByMonthSeries($user)->hasData())->toBeFalse();
});

it('plots savings as one series per currency', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id]);

    PriceDropEvent::factory()->create([
        'user_id' => $user->id,
        'product_id' => $product->id,
        'currency' => 'EUR',
        'drop_abs' => '3.75',
        'fired_at' => CarbonImmutable::now()->startOfMonth()->addDays(2),
    ]);
    PriceDropEvent::factory()->create([
        'user_id' => $user->id,
        'product_id' => $product->id,
        'currency' => 'USD',
        'drop_abs' => '10.00',
        'fired_at' => CarbonImmutable::now()->startOfMonth()->addDays(2),
    ]);

    $chart = new SavingsByMonthSeries($user)->chart();
    $month = CarbonImmutable::now();

    expect($chart['months'])->toHaveCount(12)
        ->and($chart['months'][11])->toBe(['short' => $month->format("M 'y"), 'long' => $month->format('F Y')])
        ->and(data_get($chart['series'], '*.currency'))->toBe(['EUR', 'USD'])
        ->and(data_get($chart['series'], '*.label'))->toBe(['€ saved', '$ saved'])
        ->and($chart['series'][0]['values'][11])->toBe(3.75)
        ->and($chart['series'][0]['texts'][11])->toBe('€3.75')
        ->and($chart['series'][1]['values'][11])->toBe(10.0);
});

it('keeps the savings chart off the dashboard', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id]);
    PriceDropEvent::factory()->create([
        'user_id' => $user->id,
        'product_id' => $product->id,
        'currency' => 'EUR',
        'drop_abs' => '2.00',
        'fired_at' => CarbonImmutable::now(),
    ]);

    $this->actingAs($user);

    expect(propsText($this->get(route('app.dashboard'))->assertOk()))->not->toContain('€2.00')->not->toContain('€ saved');
});

it('keeps the alert history off the dashboard', function (): void {
    // An account with no alerts would pass this whether the timeline moved or
    // not, so the alert the history would list is seeded first.
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'title' => 'Coffee beans 1 kg']);

    $user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => PriceDropNotification::class,
        'data' => [
            'title' => 'Coffee beans 1 kg',
            'product_id' => $product->id,
            'currency' => 'EUR',
            'drop_percent' => 12.3,
            'drop_absolute' => '1.50',
        ],
        'read_at' => now(),
    ]);

    $this->actingAs($user);

    // Not the product title: it is legitimately on the dashboard already,
    // under "Recently added".
    expect(propsText($this->get(route('app.dashboard'))->assertOk()))
        ->toContain('Coffee beans 1 kg')
        ->not->toContain('12.3')
        ->not->toContain('1.50');
});

it('nudges an account that tracks a product at only one shop', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id]);
    Shop::factory()->create(['product_id' => $product->id]);

    $this->actingAs($user);

    expect(dashboardProp('overview.addSecondShopTo'))->not->toBeNull();
});

it('points the nudge at the product with the add-shop form already open', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id]);
    Shop::factory()->create(['product_id' => $product->id]);

    $this->actingAs($user);

    // The page links to it with `add-shop` in the address.
    expect(dashboardProp('overview.addSecondShopTo'))->toBe($product->id);
});

it('drops the nudge once any product has two shops', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id]);
    Shop::factory()->count(2)->create(['product_id' => $product->id]);

    $this->actingAs($user);

    expect(dashboardProp('overview.addSecondShopTo'))->toBeNull();
});

it('does not nudge an account with nothing tracked', function (): void {
    // That account gets the "track your first product" callout instead.
    $this->actingAs(User::factory()->create());

    expect(dashboardProp('overview.addSecondShopTo'))->toBeNull();
});

it('filters the product list by tracking state', function (): void {
    $user = User::factory()->create();
    Product::factory()->create(['user_id' => $user->id, 'title' => 'Still watching', 'active' => true]);
    Product::factory()->create(['user_id' => $user->id, 'title' => 'On hold', 'active' => false]);

    $this->actingAs($user);

    expect(listedTitles())->toEqualCanonicalizing(['Still watching', 'On hold'])
        ->and(listedTitles(['status' => 'active']))->toBe(['Still watching'])
        ->and(listedTitles(['status' => 'paused']))->toBe(['On hold'])
        ->and(listedTitles(['status' => 'nonsense']))->toEqualCanonicalizing(['Still watching', 'On hold']);
});

it('leaves a drop with no honest money figure out of the monthly savings', function (): void {
    // A cross-size drop has a real percentage and no saving: the winning pack
    // is a different amount from the one it is measured against. Counting it as
    // zero is right; counting the pack difference would be a number nobody saved.
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create();

    PriceDropEvent::factory()->create([
        'user_id' => $user->id,
        'product_id' => $product->id,
        'currency' => 'EUR',
        'drop_abs' => '2.50',
        'fired_at' => CarbonImmutable::now()->startOfMonth()->addDays(2),
    ]);

    PriceDropEvent::factory()->create([
        'user_id' => $user->id,
        'product_id' => $product->id,
        'currency' => 'EUR',
        'drop_abs' => null,
        'reference_price' => null,
        'comparison_unit' => 'g',
        'fired_at' => CarbonImmutable::now()->startOfMonth()->addDays(3),
    ]);

    $data = new SavingsByMonthSeries($user)->data();
    $euro = collect($data['datasets'])->keyBy('currency')->get('EUR', ['data' => []])['data'];

    expect(end($euro))->toBe(2.5);
});

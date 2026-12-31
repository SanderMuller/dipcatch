<?php declare(strict_types=1);

use App\Enums\PriceDisplay;
use App\Models\PriceDropEvent;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

it('invites a new account to track its first product', function (): void {
    $this->actingAs(User::factory()->create());

    // Nothing in "Recently added" shows the invitation in its place.
    expect(dashboardProp('overview.recent'))->toBe([]);
});

it('offers the create action below the plan limit', function (): void {
    $this->actingAs(User::factory()->create());

    expect(dashboardProp('canAddProduct'))->toBeTrue();
});

it('states the limit instead of offering creation when the plan is full', function (): void {
    $user = User::factory()->create();
    Product::factory()->count(20)->create(['user_id' => $user->id]);

    $this->actingAs($user);

    expect(dashboardProp('canAddProduct'))->toBeFalse();
});

it('shows recently added products, paused ones included, and nobody elses', function (): void {
    $user = User::factory()->create();
    // Paused: the strip answers "what am I watching", which a paused product
    // is still part of — the active filter belongs to the count above it.
    Product::factory()->create(['user_id' => $user->id, 'title' => 'My paused product', 'active' => false]);
    Product::factory()->create(['title' => 'Someone elses product']);

    $this->actingAs($user);

    expect(data_get(dashboardProp('overview.recent'), '*.title'))->toBe(['My paused product']);
});

it('lists active drops and nobody elses', function (): void {
    $user = User::factory()->create();

    foreach (['My dropped product' => $user, 'Someone elses drop' => User::factory()->create()] as $title => $owner) {
        $product = Product::factory()->for($owner)->create(['title' => $title, 'cheapest_price' => '7.99', 'last_notified_price' => '7.99', 'last_notified_at' => now()]);
        PriceDropEvent::factory()->create(['user_id' => $owner->id, 'product_id' => $product->id, 'reference_price' => '9.99', 'new_price' => '7.99', 'drop_pct' => 20.0, 'currency' => 'EUR']);
    }

    $this->actingAs($user);

    expect(data_get(dashboardProp('overview.drops'), '*.title'))->toBe(['My dropped product']);
});

it('discloses bundle terms beside dashboard effective prices', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create([
        'currency' => 'EUR',
        'cheapest_price' => '2.00',
        'last_notified_price' => '2.75',
        'last_notified_at' => now(),
    ]);
    // Per unit on purpose: this test is about the per-unit headline.
    $product->forceFill(['price_display' => PriceDisplay::Unit])->save();
    $shop = Shop::factory()->for($product)->create([
        'url' => 'https://jumbo.com/producten/fanta-cassis',
        'current_price' => '2.00',
        'single_item_price' => '2.85',
        'bundle_quantity' => 2,
        'bundle_total_price' => '4.00',
        'pack_quantity' => '1500',
        'pack_unit' => 'ml',
    ]);
    $product->forceFill(['cheapest_shop_id' => $shop->id])->save();
    // In a drop, so it shows as a card: "Recently added" lists no prices.
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $product->id, 'reference_price' => '2.75', 'new_price' => '2.00', 'drop_pct' => 27.3, 'currency' => 'EUR']);

    $this->actingAs($user);

    expect(dashboardProp('overview.drops.0'))
        // The card leads per litre, with the regular price per litre struck
        // beside the deal's.
        ->toHaveKey('price.text', '€1.33 /l')
        ->toHaveKey('regularUnitPrice', '€1.90 /l')
        ->toHaveKey('bestShop.deal.bundle', ['terms' => '2 for €4.00', 'regular' => '€2.85'])
        ->toHaveKey('bestShop.shop.href', 'https://jumbo.com/producten/fanta-cassis');
});

it('shows the mcp endpoint and an empty connection list', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(route('app.connections'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('connections')
        ->where('endpoint', url('/mcp'))
        ->has('connections', 0));
});

it('shows the size of each active drop, what it fell from, and how long ago', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'title' => 'Dropped coffee', 'cheapest_price' => '7.99', 'last_notified_price' => '7.99', 'last_notified_at' => now()->subHours(3)]);
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $product->id, 'reference_price' => '9.99', 'new_price' => '7.99', 'drop_pct' => 20.0, 'currency' => 'EUR']);

    $this->actingAs($user);

    expect(dashboardProp('overview.drops.0'))
        ->toHaveKey('price.drop.percent', 20)
        ->toHaveKey('price.was.title', 'Was €9.99')
        ->toHaveKey('droppedAgo', '3 hours ago');
});

it('resolves the card figures without a query per card', function (): void {
    $queriesFor = function (int $products): int {
        $user = User::factory()->create();

        foreach (range(1, $products) as $index) {
            $product = Product::factory()->for($user)->create(['currency' => 'EUR', 'last_notified_price' => '1.00', 'last_notified_at' => now()]);
            Shop::factory()->for($product)->create(['url' => "https://ah.nl/p/{$index}", 'current_price' => '1.69', 'pack_quantity' => '200.00', 'pack_unit' => 'g']);
            Shop::factory()->for($product)->create(['url' => "https://lidl.nl/p/{$index}", 'current_price' => '1.99', 'pack_quantity' => '370.00', 'pack_unit' => 'g']);
            $product->refresh()->recomputeCheapestShop();
            PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $product->id, 'reference_price' => '2.50', 'new_price' => '1.69', 'comparison_unit' => 'g', 'reference_unit_price' => '9.0000', 'drop_pct' => 40.2, 'currency' => 'EUR']);
        }

        $this->actingAs($user);
        app()->forgetScopedInstances();
        DB::flushQueryLog();
        DB::enableQueryLog();
        expect(data_get(dashboardProp('overview.drops'), '*.price.text'))->toBe(array_fill(0, $products, '€5.38 /kg'));
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    expect($queriesFor(5))->toBe($queriesFor(1));
});

it('counts a drop only while the card shows one', function (): void {
    $user = User::factory()->create();
    // Still down: 11.95 against 14.10.
    $down = Product::factory()->for($user)->create(['title' => 'Still down', 'cheapest_price' => '11.95', 'last_notified_price' => '11.95', 'last_notified_at' => now()]);
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $down->id, 'reference_price' => '14.10', 'new_price' => '11.95', 'drop_pct' => 15.2, 'currency' => 'EUR']);
    // Latched, but back at the reference.
    $back = Product::factory()->for($user)->create(['title' => 'Back at reference', 'cheapest_price' => '14.10', 'last_notified_price' => '11.95', 'last_notified_at' => now()]);
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $back->id, 'reference_price' => '14.10', 'new_price' => '11.95', 'drop_pct' => 15.2, 'currency' => 'EUR']);

    $this->actingAs($user);

    expect(data_get(dashboardProp('overview.drops'), '*.title'))->toBe(['Still down']);
});

it('shows the products at their alert price above the drops, and only there', function (): void {
    $user = User::factory()->create();
    $atAlert = Product::factory()->for($user)->withPackTarget('8.00', ['current_price' => '7.99', 'initial_price' => '7.99'])
        ->create(['title' => 'Under my alert', 'cheapest_price' => '7.99', 'last_notified_price' => '7.99', 'last_notified_at' => now()]);
    // Also in a drop: it shows under its alert, not twice.
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $atAlert->id, 'reference_price' => '9.99', 'new_price' => '7.99', 'drop_pct' => 20.0, 'currency' => 'EUR']);
    Product::factory()->for($user)->withPackTarget('8.00', ['current_price' => '8.50', 'initial_price' => '8.50'])
        ->create(['title' => 'Above my alert', 'cheapest_price' => '8.50']);
    Product::factory()->for($user)->withPackTarget('8.00', ['current_price' => '7.00', 'initial_price' => '7.00'])
        ->create(['title' => 'Paused under alert', 'cheapest_price' => '7.00', 'active' => false]);
    Product::factory()->withPackTarget('2.00', ['current_price' => '1.00', 'initial_price' => '1.00'])
        ->create(['title' => 'Someone elses alert', 'cheapest_price' => '1.00']);

    $this->actingAs($user);

    expect(data_get(dashboardProp('overview.atAlert'), '*.title'))->toBe(['Under my alert'])
        ->and(dashboardProp('overview.drops'))->toBe([]);
});

it('leaves the alert section out when nothing is at its alert price', function (): void {
    $user = User::factory()->create();
    Product::factory()->for($user)->withPackTarget('8.00', ['current_price' => '8.50', 'initial_price' => '8.50'])
        ->create(['cheapest_price' => '8.50']);

    $this->actingAs($user);

    expect(dashboardProp('overview.atAlert'))->toBe([]);
});

it('still shows the other drops beside the products at their alert price', function (): void {
    $user = User::factory()->create();
    $atAlert = Product::factory()->for($user)->withPackTarget('8.00', ['current_price' => '7.99', 'initial_price' => '7.99'])
        ->create(['title' => 'Under my alert', 'cheapest_price' => '7.99', 'last_notified_price' => '7.99', 'last_notified_at' => now()]);
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $atAlert->id, 'reference_price' => '9.99', 'new_price' => '7.99', 'drop_pct' => 20.0, 'currency' => 'EUR']);
    $dropped = Product::factory()->for($user)->create(['title' => 'Only dropped', 'cheapest_price' => '4.00', 'last_notified_price' => '4.00', 'last_notified_at' => now()]);
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $dropped->id, 'reference_price' => '5.00', 'new_price' => '4.00', 'drop_pct' => 20.0, 'currency' => 'EUR']);

    $this->actingAs($user);

    expect(data_get(dashboardProp('overview.atAlert'), '*.title'))->toBe(['Under my alert'])
        ->and(data_get(dashboardProp('overview.drops'), '*.title'))->toBe(['Only dropped']);
});

it('says how many shops a recently added product has, and that it is paused', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['title' => 'Paused pasta', 'active' => false]);
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/pasta']);
    Shop::factory()->for($product)->create(['url' => 'https://jumbo.com/p/pasta']);

    $this->actingAs($user);

    expect(dashboardProp('overview.recent.0'))->toMatchArray(['title' => 'Paused pasta', 'shopCount' => 2, 'active' => false]);
});

it('fills the drop cards from beyond the products at their alert price', function (): void {
    $user = User::factory()->create();
    $drop = function (string $title, string $price, ?string $target) use ($user): void {
        $factory = Product::factory()->for($user);

        if ($target !== null) {
            $factory = $factory->withPackTarget($target, ['current_price' => $price, 'initial_price' => $price]);
        }

        $product = $factory->create(['title' => $title, 'cheapest_price' => $price, 'last_notified_price' => $price, 'last_notified_at' => now()]);
        PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $product->id, 'reference_price' => '10.00', 'new_price' => $price, 'drop_pct' => 50.0, 'currency' => 'EUR']);
    };

    // The six biggest drops are all at their alert price.
    foreach (range(1, 6) as $n) {
        $drop("At alert {$n}", '2.00', '3.00');
    }

    foreach (range(1, 5) as $n) {
        $drop("Plain drop {$n}", '8.00', null);
    }

    $this->actingAs($user);

    expect(dashboardProp('overview.drops'))->toHaveCount(5);
});

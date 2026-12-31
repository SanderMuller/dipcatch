<?php declare(strict_types=1);

use App\Enums\PriceDisplay;
use App\Enums\ShopKind;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Support\DashboardDigest;
use App\Support\HeadlinePrice;
use Illuminate\Support\Str;

/**
 * A product at two shops, with the lower price at `$cheapHost`, and a deal
 * running there when `$onOffer`. Without a deal, `$usualPrice` decides
 * whether €1.00 is a good price at that shop or the price it always has.
 */
function digestProduct(User $user, string $title, string $cheapHost, string $dearHost, bool $onOffer = false, string $usualPrice = '1.30'): Product
{
    $product = Product::factory()->for($user)->create(['title' => $title, 'currency' => 'EUR']);
    $cheap = Shop::factory()->for($product)->create(['url' => "https://{$cheapHost}/p/" . Str::slug($title), 'current_price' => '1.00', 'currency' => 'EUR', 'promotion_ends_at' => $onOffer ? now()->addDays(2) : null]);
    Shop::factory()->for($product)->create(['url' => "https://{$dearHost}/p/" . Str::slug($title), 'current_price' => '2.00', 'currency' => 'EUR']);
    priceHistory($cheap, $usualPrice);
    $product->refresh()->recomputeCheapestShop();

    return $product->refresh();
}

/** Pin a price for one shop's pack: the alert a product with no size has. */
function digestPackTarget(Product $product, string $host, string $target): Product
{
    $shop = $product->shops->firstWhere('host', $host);
    assert($shop instanceof Shop);

    $product->forceFill([
        'unit_price_target' => $target,
        'unit_price_target_unit' => 'pack',
        'unit_price_target_shop_id' => $shop->id,
    ])->save();

    return $product;
}

it('groups each product under the shop where it is the best buy, biggest trip first', function (): void {
    $user = User::factory()->create();
    digestProduct($user, 'Coffee', 'ah.nl', 'jumbo.com', onOffer: true);
    digestProduct($user, 'Tea', 'ah.nl', 'jumbo.com');
    digestProduct($user, 'Rice', 'ah.nl', 'jumbo.com');
    digestProduct($user, 'Milk', 'jumbo.com', 'ah.nl', onOffer: true);
    digestProduct($user, 'Juice', 'jumbo.com', 'ah.nl');

    $trips = DashboardDigest::forUser($user)->trips;

    expect(array_column($trips, 'host'))->toBe(['ah.nl', 'jumbo.com'])
        ->and(array_column($trips, 'count'))->toBe([3, 2])
        ->and(array_map(fn (Product $product): string => $product->title, $trips[0]['products']))->toEqualCanonicalizing(['Coffee', 'Tea', 'Rice']);
});

it('leaves out a shop with one best buy, or with nothing on offer', function (): void {
    $user = User::factory()->create();
    digestProduct($user, 'Coffee', 'lidl.nl', 'jumbo.com', onOffer: true);
    digestProduct($user, 'Milk', 'dirk.nl', 'jumbo.com');
    digestProduct($user, 'Juice', 'dirk.nl', 'jumbo.com');

    expect(DashboardDigest::forUser($user)->trips)->toBeEmpty();
});

it('leaves out a product whose cheapest shop no longer sells it', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['title' => 'Sold out', 'currency' => 'EUR']);
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/sold-out', 'current_price' => '1.00', 'currency' => 'EUR']);
    $product->refresh()->recomputeCheapestShop();
    $product->shops()->update(['current_in_stock' => false]);

    expect(DashboardDigest::forUser($user)->trips)->toBeEmpty();
});

it('lists a deal that ends within a week, and not one that ends later or cannot be bought', function (): void {
    $user = User::factory()->create();
    $soon = digestProduct($user, 'Soon', 'ah.nl', 'jumbo.com');
    $later = digestProduct($user, 'Later', 'ah.nl', 'jumbo.com');
    $soon->shops->firstWhere('host', 'ah.nl')?->forceFill(['promotion_ends_at' => now()->addDays(2)])->save();
    $later->shops->firstWhere('host', 'ah.nl')?->forceFill(['promotion_ends_at' => now()->addDays(20)])->save();
    $soldOut = digestProduct($user, 'Sold out', 'ah.nl', 'jumbo.com');
    $soldOut->shops->firstWhere('host', 'ah.nl')?->forceFill(['promotion_ends_at' => now()->addDays(2), 'current_in_stock' => false])->save();

    $ending = DashboardDigest::forUser($user)->endingSoon;

    expect(array_map(fn (array $row): string => $row['product']->title, $ending))->toBe(['Soon']);
});

it('leaves out a deal at a shop that another shop beats, and keeps one level with the best buy', function (): void {
    $user = User::factory()->create();
    $beaten = digestProduct($user, 'Beaten', 'ah.nl', 'jumbo.com');
    $beaten->shops->firstWhere('host', 'jumbo.com')?->forceFill(['promotion_ends_at' => now()->addDays(2)])->save();
    $level = digestProduct($user, 'Level', 'ah.nl', 'jumbo.com');
    Shop::factory()->for($level)->create(['url' => 'https://dirk.nl/p/level', 'current_price' => '1.00', 'currency' => 'EUR', 'promotion_ends_at' => now()->addDays(2)]);

    $ending = DashboardDigest::forUser($user)->endingSoon;

    expect(array_map(fn (array $row): string => $row['product']->title . ' at ' . $row['shop']->host, $ending))->toBe(['Level at dirk.nl']);
});

it('compares per unit as the headline does: unrounded, and only a size that may win', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['title' => 'Bars', 'currency' => 'EUR']);
    $pack = ['currency' => 'EUR', 'pack_quantity' => '800.00', 'pack_unit' => 'piece'];
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/bars', 'current_price' => '21.98', ...$pack]);
    // 0.0275 a piece at four decimals, as the cheaper one, but dearer unrounded.
    Shop::factory()->for($product)->create(['url' => 'https://jumbo.com/p/bars', 'current_price' => '21.99', 'promotion_ends_at' => now()->addDays(2), ...$pack]);
    // The same price, on a size borrowed from the other shops.
    Shop::factory()->for($product)->create(['url' => 'https://dirk.nl/p/bars', 'current_price' => '21.98', 'currency' => 'EUR', 'promotion_ends_at' => now()->addDays(2)]);
    $product->refresh()->recomputeCheapestShop();

    expect(DashboardDigest::forUser($user)->endingSoon)->toBeEmpty();
});

it('keeps the deal at the cheapest shop per unit, also for an owner who shows pack prices', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['title' => 'Coffee', 'currency' => 'EUR', 'price_display' => PriceDisplay::Pack]);
    // €2.00 a kilo against €3.96: the bigger bag is the best buy, though the small one costs less.
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/coffee', 'current_price' => '2.00', 'currency' => 'EUR', 'pack_quantity' => '1000.00', 'pack_unit' => 'g', 'promotion_ends_at' => now()->addDays(2)]);
    Shop::factory()->for($product)->create(['url' => 'https://jumbo.com/p/coffee', 'current_price' => '0.99', 'currency' => 'EUR', 'pack_quantity' => '250.00', 'pack_unit' => 'g', 'promotion_ends_at' => now()->addDays(3)]);
    $product->refresh()->recomputeCheapestShop();

    expect(array_map(fn (array $row): string => $row['shop']->host, DashboardDigest::forUser($user)->endingSoon))->toBe(['ah.nl']);
});

it('keeps a deal level per unit at another pack size', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['title' => 'Nuts', 'currency' => 'EUR']);
    // Both €7.00 a kilo.
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/nuts', 'current_price' => '1.40', 'currency' => 'EUR', 'pack_quantity' => '200.00', 'pack_unit' => 'g', 'promotion_ends_at' => now()->addDays(2)]);
    Shop::factory()->for($product)->create(['url' => 'https://jumbo.com/p/nuts', 'current_price' => '2.10', 'currency' => 'EUR', 'pack_quantity' => '300.00', 'pack_unit' => 'g', 'promotion_ends_at' => now()->addDays(3)]);
    $product->refresh()->recomputeCheapestShop();

    expect(array_map(fn (array $row): string => $row['shop']->host, DashboardDigest::forUser($user)->endingSoon))->toBe(['ah.nl', 'jumbo.com']);
});

it('still finds a buyable deal behind many earlier ones that cannot be bought', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 13) as $day) {
        $soldOut = digestProduct($user, "Sold out {$day}", 'ah.nl', 'jumbo.com');
        $soldOut->shops->firstWhere('host', 'ah.nl')?->forceFill(['promotion_ends_at' => now()->addHours($day), 'current_in_stock' => false])->save();
    }

    $buyable = digestProduct($user, 'Buyable', 'ah.nl', 'jumbo.com');
    $buyable->shops->firstWhere('host', 'ah.nl')?->forceFill(['promotion_ends_at' => now()->addDays(3)])->save();

    expect(array_map(fn (array $row): string => $row['product']->title, DashboardDigest::forUser($user)->endingSoon))->toBe(['Buyable']);
});

it('names this account\'s shops that fail to read and products at one shop only', function (): void {
    $user = User::factory()->create();
    $broken = digestProduct($user, 'Broken', 'ah.nl', 'jumbo.com');
    $broken->shops->firstWhere('host', 'jumbo.com')?->forceFill(['consecutive_failures' => 3])->save();
    $single = Product::factory()->for($user)->create(['title' => 'Lonely', 'currency' => 'EUR']);
    Shop::factory()->for($single)->create(['url' => 'https://ah.nl/p/lonely', 'current_price' => '1.00', 'currency' => 'EUR']);
    $other = digestProduct(User::factory()->create(), 'Not mine', 'ah.nl', 'lidl.nl');
    $other->shops->firstWhere('host', 'lidl.nl')?->forceFill(['consecutive_failures' => 5])->save();

    $digest = DashboardDigest::forUser($user);

    expect(array_map(fn (array $row): string => $row['shop']->host, $digest->failing))->toBe(['jumbo.com'])
        ->and(array_map(fn (Product $product): string => $product->title, $digest->singleShop))->toBe(['Lonely']);
});

it('shows where to shop this week on the dashboard, and only this account\'s products', function (): void {
    $user = User::factory()->create();
    digestProduct($user, 'My coffee', 'ah.nl', 'jumbo.com', onOffer: true);
    digestProduct($user, 'My tea', 'ah.nl', 'jumbo.com');
    digestProduct(User::factory()->create(), 'Someone elses tea', 'ah.nl', 'jumbo.com', onOffer: true);

    $this->actingAs($user);

    $trips = dashboardProp('overview.trips');

    expect(data_get($trips, '*.shop.host'))->toBe(['ah.nl'])
        ->and(data_get($trips, '*.products.*.title'))->toEqualCanonicalizing(['My coffee', 'My tea']);
});

it('puts shops with a store before online-only ones, whatever their size', function (): void {
    $user = User::factory()->create();
    digestProduct($user, 'Coffee', 'bol.com', 'jumbo.com', onOffer: true);
    digestProduct($user, 'Tea', 'bol.com', 'jumbo.com');
    digestProduct($user, 'Rice', 'bol.com', 'jumbo.com');
    digestProduct($user, 'Milk', 'ah.nl', 'jumbo.com', onOffer: true);
    digestProduct($user, 'Juice', 'ah.nl', 'jumbo.com');

    $trips = DashboardDigest::forUser($user)->trips;

    expect(array_column($trips, 'hasStore', 'host'))->toBe(['bol.com' => false, 'ah.nl' => true]);

    $this->actingAs($user);

    // The page puts the shops with a store first.
    expect(data_get(dashboardProp('overview.trips'), '*.hasStore'))->toBe([false, true]);
});

it('links a trip\'s best buys and its offers to the product list rows they count', function (): void {
    $user = User::factory()->create();
    digestProduct($user, 'Coffee', 'ah.nl', 'jumbo.com', onOffer: true);
    digestProduct($user, 'Tea', 'ah.nl', 'jumbo.com');
    digestProduct($user, 'Milk', 'jumbo.com', 'ah.nl');
    digestProduct($user, 'Juice', 'jumbo.com', 'ah.nl');

    $this->actingAs($user);

    // Best buys alone, nothing on offer at Jumbo: no trip to recommend.
    expect(data_get(dashboardProp('overview.trips'), '*.shop.host'))->toBe(['ah.nl'])
        // The addresses the page links to.
        ->and(listedTitles(['shop' => 'ah.nl', 'bestBuy' => 'true']))->toEqualCanonicalizing(['Coffee', '[drop]', 'Tea'])
        ->and(listedTitles(['shop' => 'ah.nl', 'bestBuy' => 'true', 'discounted' => 'true']))->toBe(['Coffee']);
});

it('finds the same best buys for a shop as the trip counts', function (): void {
    $user = User::factory()->create();
    $coffee = digestProduct($user, 'Coffee', 'ah.nl', 'jumbo.com');
    $tea = digestProduct($user, 'Tea', 'ah.nl', 'jumbo.com');
    digestProduct($user, 'Milk', 'jumbo.com', 'ah.nl');
    digestProduct(User::factory()->create(), 'Not mine', 'ah.nl', 'jumbo.com');

    $coffee->shops->firstWhere('host', 'ah.nl')?->forceFill(['promotion_ends_at' => now()->addDays(2)])->save();
    // A deal at the shop that is not the best buy does not put a product on offer in this trip.
    $tea->shops->firstWhere('host', 'jumbo.com')?->forceFill(['promotion_ends_at' => now()->addDays(2)])->save();

    $trip = collect(DashboardDigest::forUser($user)->trips)->firstWhere('host', 'ah.nl');

    expect(DashboardDigest::bestBuyIds($user, 'ah.nl'))->toEqualCanonicalizing([$coffee->id, $tea->id])
        ->and($trip['count'] ?? null)->toBe(2)
        ->and(DashboardDigest::bestBuyIds($user, 'ah.nl', onOfferOnly: true))->toBe([$coffee->id]);
});

it('keeps the five biggest trips', function (): void {
    $user = User::factory()->create();
    digestProduct($user, 'Extra at ah.nl', 'ah.nl', 'bol.com');

    foreach (['ah.nl', 'jumbo.com', 'dirk.nl', 'lidl.nl', 'spar.nl', 'plus.nl'] as $host) {
        digestProduct($user, "Deal at {$host}", $host, 'bol.com', onOffer: true);
        digestProduct($user, "Plain at {$host}", $host, 'bol.com');
    }

    expect(array_column(DashboardDigest::forUser($user)->trips, 'host'))->toBe(['ah.nl', 'dirk.nl', 'jumbo.com', 'lidl.nl', 'plus.nl']);
});

it('lists what is worth a look, with a way to add a shop to a product at one shop', function (): void {
    $user = User::factory()->create();
    $ending = digestProduct($user, 'Ending deal', 'ah.nl', 'jumbo.com');
    $ending->shops->firstWhere('host', 'ah.nl')?->forceFill(['promotion_ends_at' => now()->addDays(2)])->save();
    $broken = digestProduct($user, 'Broken page', 'ah.nl', 'jumbo.com');
    $broken->shops->firstWhere('host', 'jumbo.com')?->forceFill(['consecutive_failures' => 3])->save();
    $single = Product::factory()->for($user)->create(['title' => 'Lonely', 'currency' => 'EUR']);
    Shop::factory()->for($single)->create(['url' => 'https://ah.nl/p/lonely', 'current_price' => '1.00', 'currency' => 'EUR']);

    $this->actingAs($user);

    $rows = array_column(rowsOf(dashboardProp('overview.worthALook')), null, 'kind');

    expect($rows['ending']['note'])->toStartWith('Deal at Albert Heijn ends')
        ->and($rows['ending']['product']['id'])->toBe($ending->id)
        ->and($rows['failing']['note'])->toStartWith('DipCatch cannot read Jumbo right now.')
        ->and($rows['failing']['product']['id'])->toBe($broken->id)
        // The page adds "Add a shop" to a product at one shop.
        ->and($rows['single'])->toMatchArray(['note' => 'Tracked at one shop only.'])
        ->and($rows['single']['product']['id'])->toBe($single->id);
});

it('counts a best buy at its alert price apart from the other offers', function (): void {
    $user = User::factory()->create();
    digestPackTarget(digestProduct($user, 'Coffee', 'ah.nl', 'jumbo.com', onOffer: true), 'ah.nl', '1.50');
    digestPackTarget(digestProduct($user, 'Tea', 'ah.nl', 'jumbo.com', onOffer: true), 'ah.nl', '1.00');
    digestProduct($user, 'Rice', 'ah.nl', 'jumbo.com', onOffer: true);
    digestProduct($user, 'Milk', 'ah.nl', 'jumbo.com');
    $this->actingAs($user);

    expect(DashboardDigest::forUser($user)->trips[0])->toMatchArray(['count' => 4, 'atAlert' => 2, 'onOffer' => 1])
        ->and(dashboardProp('overview.trips.0'))
        ->toMatchArray(['count' => 4, 'atAlert' => 2, 'onOffer' => 1])
        ->toHaveKey('shop.name', 'Albert Heijn');
});

it('leaves out a product at the price it usually has there, so a trip can fall below two', function (): void {
    $user = User::factory()->create();
    digestProduct($user, 'Coffee', 'ah.nl', 'jumbo.com', onOffer: true);
    digestProduct($user, 'Pizza', 'ah.nl', 'jumbo.com', usualPrice: '1.00');

    expect(DashboardDigest::forUser($user)->trips)->toBeEmpty()
        ->and(DashboardDigest::bestBuyIds($user, 'ah.nl'))->toHaveCount(1);
});

it('leaves out a product with too little history to say its price is good', function (): void {
    $user = User::factory()->create();
    digestProduct($user, 'Coffee', 'ah.nl', 'jumbo.com', onOffer: true);
    $new = digestProduct($user, 'New', 'ah.nl', 'jumbo.com');
    $new->shops->firstWhere('host', 'ah.nl')?->priceChecks()->where('checked_at', '<', now()->subDays(10))->delete();

    expect(DashboardDigest::forUser($user)->trips)->toBeEmpty();
});

it('counts a product at its alert price when another shop sells it too, even at its usual price', function (): void {
    $user = User::factory()->create();
    digestProduct($user, 'Coffee', 'ah.nl', 'jumbo.com', onOffer: true);
    digestPackTarget(digestProduct($user, 'Tea', 'ah.nl', 'jumbo.com', usualPrice: '1.00'), 'ah.nl', '1.50');

    expect(DashboardDigest::forUser($user)->trips[0] ?? null)->toMatchArray(['host' => 'ah.nl', 'count' => 2, 'atAlert' => 1]);
});

it('counts a product sold at one shop only when it is on offer there', function (bool $onOffer): void {
    $user = User::factory()->create();
    digestProduct($user, 'Coffee', 'ah.nl', 'jumbo.com', onOffer: true);
    $only = Product::factory()->for($user)->create(['title' => 'Only at ah', 'currency' => 'EUR']);
    $shop = Shop::factory()->for($only)->create(['url' => 'https://ah.nl/p/only', 'current_price' => '1.00', 'currency' => 'EUR', 'promotion_ends_at' => $onOffer ? now()->addDays(2) : null]);
    $only->forceFill(['unit_price_target' => '1.50', 'unit_price_target_unit' => 'pack', 'unit_price_target_shop_id' => $shop->id])->save();
    // A good price and at the alert price: neither is enough on its own here.
    priceHistory($shop, '1.30');
    $only->refresh()->recomputeCheapestShop();

    expect(array_column(DashboardDigest::forUser($user)->trips, 'count'))->toBe($onOffer ? [2] : []);
})->with(['on offer' => true, 'not on offer' => false]);

it('counts a product only on offer when its other shop is switched off or only a link', function (bool $active, ShopKind $kind): void {
    $user = User::factory()->create();
    digestProduct($user, 'Coffee', 'ah.nl', 'jumbo.com', onOffer: true);
    $tea = digestProduct($user, 'Tea', 'ah.nl', 'jumbo.com');
    $tea->shops->firstWhere('host', 'jumbo.com')?->forceFill(['active' => $active, 'kind' => $kind, 'current_price' => $kind === ShopKind::Reference ? null : '2.00'])->save();

    expect(DashboardDigest::forUser($user->refresh())->trips)->toBeEmpty();
})->with([
    'switched off' => [false, ShopKind::Tracked],
    'a link only' => [true, ShopKind::Reference],
]);

it('lists a product at its alert price under best buys here, even at its usual price', function (): void {
    $user = User::factory()->create();
    digestPackTarget(digestProduct($user, 'Tea', 'ah.nl', 'jumbo.com', usualPrice: '1.00'), 'ah.nl', '1.50');

    expect(DashboardDigest::bestBuyIds($user, 'ah.nl'))->toHaveCount(1);
});

it('does not count the alert price of another shop than the one the product leads with', function (): void {
    $user = User::factory()->create();
    digestProduct($user, 'Coffee', 'ah.nl', 'jumbo.com', onOffer: true);
    // The €1.50 target is for jumbo.com's pack, which states no size, and
    // jumbo.com's €1.00 meets it; ah.nl leads per kilo at €5.00.
    $rice = Product::factory()->for($user)->create(['title' => 'Rice', 'currency' => 'EUR']);
    $jumbo = Shop::factory()->for($rice)->create(['url' => 'https://jumbo.com/p/rice', 'current_price' => '1.00']);
    $rice->forceFill(['unit_price_target' => '1.50', 'unit_price_target_unit' => 'pack', 'unit_price_target_shop_id' => $jumbo->id])->save();
    $ah = Shop::factory()->for($rice)->create(['url' => 'https://ah.nl/p/rice', 'current_price' => '5.00', 'pack_quantity' => '1000.00', 'pack_unit' => 'g']);
    priceHistory($ah, '5.00');
    $rice->refresh()->recomputeCheapestShop();

    expect(HeadlinePrice::of($rice->refresh())->buyableShop()?->host)->toBe('ah.nl')
        ->and($rice->unit_price_target_unit)->toBe('pack')
        ->and($rice->isAtTarget())->toBeTrue()
        ->and(DashboardDigest::forUser($user)->trips)->toBeEmpty()
        ->and(DashboardDigest::bestBuyIds($user, 'ah.nl'))->toHaveCount(1);
});

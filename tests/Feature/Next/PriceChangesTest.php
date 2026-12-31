<?php declare(strict_types=1);

use App\Charts\PriceChangeAction;
use App\Charts\PriceChangeLog;
use App\Enums\ScrapeStatus;
use App\Models\LargeDropCheck;
use App\Models\PriceCheck;
use App\Models\PriceDropEvent;
use App\Models\Product;
use App\Models\ProductCheapestHistory;
use App\Models\Shop;
use App\Models\TargetPriceEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

/** A Pro owner's product with one shop, its price history written by `segment()`. */
function priceLogProduct(bool $pro = true): Shop
{
    $user = User::factory()->create();

    if ($pro) {
        subscribeUser($user, 'active');
    }

    $product = Product::factory()->for($user)->create(['currency' => 'EUR']);

    return Shop::factory()->for($product)->create(['url' => 'https://drogist.test/p/1']);
}

/** One segment, started `$daysAgo` days ago and ended at the next one; returns its triggering check id. */
function segment(Shop $shop, ?string $price, float $daysAgo, ?float $endedDaysAgo = null, array $attributes = []): int
{
    $check = PriceCheck::factory()->for($shop)->create(['price' => $price]);

    ProductCheapestHistory::factory()->for($shop->product()->sole())->create([
        'cheapest_shop_id' => $shop->id,
        'cheapest_price' => $price,
        'started_at' => now()->subMinutes((int) ($daysAgo * 1440)),
        'ended_at' => $endedDaysAgo === null ? null : now()->subMinutes((int) ($endedDaysAgo * 1440)),
        'triggering_price_check_id' => $check->id,
    ] + $attributes);

    return (int) $check->id;
}

/** @return list<array<string, mixed>> */
function logRows(Shop $shop, ?CarbonImmutable $windowStart = null): array
{
    return new PriceChangeLog($shop->product()->sole(), $windowStart)->rows();
}

test('lists each change of the lowest price, newest first, with the shop and the change', function (): void {
    $shop = priceLogProduct();
    segment($shop, '6.49', 10, 3);
    segment($shop, '6.99', 3);

    $rows = logRows($shop);

    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toMatchArray(['shop' => 'drogist.test', 'from' => '6.49', 'to' => '6.99', 'changePct' => 8, 'action' => null])
        ->and($rows[1])->toMatchArray(['from' => null, 'to' => '6.49', 'changePct' => null]);
});

test('says DipCatch caught a wrong price on a rejected dip, and nothing on the return', function (): void {
    $shop = priceLogProduct();
    segment($shop, '6.49', 10, 2);
    $dip = segment($shop, '3.39', 2, 1.99);
    segment($shop, '6.49', 1.99);
    LargeDropCheck::factory()->rejected()->create(['shop_id' => $shop->id, 'product_id' => $shop->product_id, 'price_check_id' => $dip]);

    $rows = logRows($shop);

    expect($rows[0]['action'])->toBeNull()
        ->and($rows[1]['action'])->toBe(PriceChangeAction::WrongPriceCaught);
});

test('names the alert, the reached alert price and the re-check by what happened', function (): void {
    $shop = priceLogProduct();
    segment($shop, '9.00', 20, 15);
    $confirmed = segment($shop, '4.00', 15, 12);
    $answer = PriceCheck::factory()->for($shop)->create(['price' => '4.00']);
    $small = segment($shop, '8.00', 12, 9);
    segment($shop, '7.00', 9, 6);
    $givenUp = segment($shop, '3.00', 6, 3);
    $waiting = segment($shop, '2.00', 0.5);

    LargeDropCheck::factory()->confirmed()->create(['shop_id' => $shop->id, 'product_id' => $shop->product_id, 'price_check_id' => $confirmed, 'resolved_by_price_check_id' => $answer->id]);
    PriceDropEvent::factory()->create(['product_id' => $shop->product_id, 'price_check_id' => $answer->id]);
    PriceDropEvent::factory()->create(['product_id' => $shop->product_id, 'price_check_id' => $small]);
    TargetPriceEvent::factory()->create(['product_id' => $shop->product_id, 'shop_id' => $shop->id, 'fired_at' => now()->subDays(8)]);
    LargeDropCheck::factory()->create(['shop_id' => $shop->id, 'product_id' => $shop->product_id, 'price_check_id' => $givenUp, 'asked_at' => now()->subDays(6)]);
    LargeDropCheck::factory()->create(['shop_id' => $shop->id, 'product_id' => $shop->product_id, 'price_check_id' => $waiting, 'asked_at' => now()->subHours(12)]);

    expect(array_column(logRows($shop), 'action'))->toBe([
        PriceChangeAction::Rechecking,
        PriceChangeAction::RecheckFailed,
        PriceChangeAction::ReachedAlertPrice,
        PriceChangeAction::Alert,
        PriceChangeAction::ConfirmedAlert,
        null,
    ]);
});

test('says the price held when a confirmed drop sent no alert', function (): void {
    $shop = priceLogProduct();
    segment($shop, '9.00', 20, 15);
    $dip = segment($shop, '4.00', 15);
    LargeDropCheck::factory()->confirmed()->create(['shop_id' => $shop->id, 'product_id' => $shop->product_id, 'price_check_id' => $dip]);

    expect(logRows($shop)[0]['action'])->toBe(PriceChangeAction::Confirmed);
});

test('finds the alert price reached after a skipped segment, under the change before it', function (): void {
    $shop = priceLogProduct();
    segment($shop, '9.00', 20, 10);
    segment($shop, '5.00', 10, 5);
    segment($shop, '5.00', 5, attributes: ['pack_quantity' => '250.00', 'pack_unit' => 'ml']);
    TargetPriceEvent::factory()->create(['product_id' => $shop->product_id, 'shop_id' => $shop->id, 'fired_at' => now()->subDays(2)]);

    $rows = logRows($shop);

    expect($rows)->toHaveCount(2)
        ->and($rows[0]['action'])->toBe(PriceChangeAction::ReachedAlertPrice);
});

test('skips a segment that moved only the best value or the pack size', function (): void {
    $shop = priceLogProduct();
    segment($shop, '6.49', 10, 5);
    segment($shop, '6.49', 5, attributes: ['pack_quantity' => '250.00', 'pack_unit' => 'ml']);

    expect(logRows($shop))->toHaveCount(1);
});

test('names no shop for a change set before the shop was pointed at another page', function (): void {
    $shop = priceLogProduct();
    segment($shop, '6.49', 10);
    $shop->forceFill(['repointed_at' => now()->subDays(5)])->save();

    expect(logRows($shop)[0]['shop'])->toBeNull();
});

test('keeps a change before the window out, but uses it as the old price', function (): void {
    $shop = priceLogProduct();
    segment($shop, '9.00', 100, 20);
    segment($shop, '6.00', 20);

    $rows = logRows($shop, CarbonImmutable::now()->subDays(30));

    expect($rows)->toHaveCount(1)
        ->and($rows[0])->toMatchArray(['from' => '9.00', 'to' => '6.00']);
});

test('reads the list in a fixed number of queries', function (): void {
    $shop = priceLogProduct();
    foreach (range(1, 12) as $day) {
        segment($shop, (5 + $day) . '.00', 40 - $day * 2, 38 - $day * 2);
    }

    $log = new PriceChangeLog($shop->product()->sole(), windowStart: null);

    DB::enableQueryLog();
    $log->rows();

    expect(DB::getQueryLog())->toHaveCount(6);
});

test('a Pro owner opens the list and pages it ten at a time', function (): void {
    $shop = priceLogProduct();
    foreach (range(1, 12) as $day) {
        segment($shop, (5 + $day) . '.00', 40 - $day * 2, 38 - $day * 2);
    }

    $product = $shop->product()->sole();
    $this->actingAs($product->user()->sole());

    // Not read before the list opens: the page itself carries none of it.
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('history.changes', 'list')
        ->missing('history.changes.rows'));

    $this->getJson(route('app.products.price-changes', [$product, 'range' => '90', 'limit' => 10]))
        ->assertOk()
        ->assertJsonCount(10, 'rows')
        ->assertJsonPath('hasMore', true)
        ->assertJsonPath('rows.0.shop', 'drogist.test');
    $this->getJson(route('app.products.price-changes', [$product, 'range' => '90', 'limit' => 20]))
        ->assertOk()
        ->assertJsonCount(12, 'rows')
        ->assertJsonPath('hasMore', false);
});

test('a Free owner sees the Pro note and no rows', function (): void {
    configureStripe();
    $shop = priceLogProduct(pro: false);
    segment($shop, '6.49', 10);

    $product = $shop->product()->sole();
    $this->actingAs($product->user()->sole());

    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('history.changes', 'offer'));
    $this->getJson(route('app.products.price-changes', [$product, 'range' => '90', 'limit' => 10]))->assertForbidden();
});

test('a Free owner sees no list at all while Pro cannot be bought', function (): void {
    $shop = priceLogProduct(pro: false);

    $product = $shop->product()->sole();
    $this->actingAs($product->user()->sole());

    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('history.changes', null));
});

test('another account cannot open the list', function (): void {
    $shop = priceLogProduct();

    $user = User::factory()->create();
    subscribeUser($user);

    $this->actingAs($user)
        ->getJson(route('app.products.price-changes', [$shop->product()->sole(), 'range' => '90', 'limit' => 10]))
        ->assertNotFound();
});

test('the product page shows the toggle and the public page does not', function (): void {
    $shop = priceLogProduct();
    $product = $shop->product()->sole();
    segment($shop, '6.49', 10);

    $this->actingAs($product->user()->sole());
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('history.changes', 'list'));

    $product->forceFill(['share_slug' => str_repeat('a', 32)])->save();

    $this->get((string) $product->publicShareUrl())->assertOk()->assertDontSeeHtml('data-test="price-changes"');
});

/** One segment on a product compared per litre: the cheapest pack at one shop, the best value at another. */
function unitSegment(Shop $cheapest, Shop $bestValue, string $cheapestPrice, string $bestValuePrice, float $daysAgo, ?float $endedDaysAgo = null, string $quantity = '250.00', string $unit = 'ml'): int
{
    $check = PriceCheck::factory()->for($bestValue)->create(['price' => $bestValuePrice]);

    ProductCheapestHistory::factory()->for($cheapest->product()->sole())->create([
        'cheapest_shop_id' => $cheapest->id,
        'cheapest_price' => $cheapestPrice,
        'best_value_shop_id' => $bestValue->id,
        'best_value_price' => $bestValuePrice,
        'pack_quantity' => $quantity,
        'pack_unit' => $unit,
        'started_at' => now()->subMinutes((int) ($daysAgo * 1440)),
        'ended_at' => $endedDaysAgo === null ? null : now()->subMinutes((int) ($endedDaysAgo * 1440)),
        'triggering_price_check_id' => $check->id,
    ]);

    return (int) $check->id;
}

test('follows the best value per unit on a product compared in a unit, as its alerts do', function (): void {
    $cheapest = priceLogProduct();
    $product = $cheapest->product()->sole();
    $product->forceFill(['best_value_pack_unit' => 'ml'])->save();
    $bestValue = Shop::factory()->for($product)->create(['url' => 'https://value.test/p/1']);

    unitSegment($cheapest, $bestValue, '3.75', '6.49', 10, 5);
    // Only the cheapest pack moved: the best value per litre did not.
    unitSegment($cheapest, $bestValue, '3.50', '6.49', 5, 2);
    $dip = unitSegment($cheapest, $bestValue, '3.50', '3.39', 2);
    LargeDropCheck::factory()->rejected()->create(['shop_id' => $bestValue->id, 'product_id' => $product->id, 'price_check_id' => $dip]);

    $rows = logRows($cheapest);

    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toMatchArray(['shop' => 'value.test', 'from' => '25.9600', 'to' => '13.5600', 'unit' => 'ml', 'action' => PriceChangeAction::WrongPriceCaught])
        ->and($rows[1])->toMatchArray(['from' => null, 'to' => '25.9600', 'unit' => 'ml']);

    $this->actingAs($product->user()->sole());

    $this->getJson(route('app.products.price-changes', [$product, 'range' => '90', 'limit' => 10]))
        ->assertOk()
        ->assertJsonPath('rows.0.from', '€25.96 per litre')
        ->assertJsonPath('rows.0.to', '€13.56 per litre')
        ->assertJsonPath('rows.0.action.caught', true)
        ->assertJsonPath('rows.1.to', '€25.96 per litre');
});

test('leaves out a segment measured in another unit than the product compares in now', function (): void {
    $cheapest = priceLogProduct();
    $product = $cheapest->product()->sole();
    $product->forceFill(['best_value_pack_unit' => 'g'])->save();

    unitSegment($cheapest, $cheapest, '4.99', '4.99', 10, 5, '20.00', 'piece');
    unitSegment($cheapest, $cheapest, '3.99', '3.99', 5, null, '560.00', 'g');

    $rows = logRows($cheapest);

    expect($rows)->toHaveCount(1)
        ->and($rows[0])->toMatchArray(['from' => null, 'to' => '7.1250', 'unit' => 'g']);
});

/** A segment opened by `$reader`'s reading, for a change another shop's reading caused. */
function segmentReadAt(Shop $cheapest, Shop $reader, string $price, float $daysAgo, ?float $endedDaysAgo = null, array $reading = []): void
{
    $check = PriceCheck::factory()->for($reader)->create(['price' => $price] + $reading);

    ProductCheapestHistory::factory()->for($cheapest->product()->sole())->create([
        'cheapest_shop_id' => $cheapest->id,
        'cheapest_price' => $price,
        'started_at' => now()->subMinutes((int) ($daysAgo * 1440)),
        'ended_at' => $endedDaysAgo === null ? null : now()->subMinutes((int) ($endedDaysAgo * 1440)),
        'triggering_price_check_id' => $check->id,
    ]);
}

test('says the shop with the lowest price went out of stock, or could not be read, when that moved the price', function (array $reading, PriceChangeAction $action, string $text): void {
    $usual = priceLogProduct();
    $product = $usual->product()->sole();
    $deal = Shop::factory()->for($product)->create(['url' => 'https://www.plusjevoordeel.test/p/1']);

    segmentReadAt($usual, $usual, '6.49', 10, 5);
    segmentReadAt($deal, $deal, '3.39', 5, 2);
    // plusjevoordeel's own reading ends its low price.
    segmentReadAt($usual, $deal, '6.49', 2, reading: $reading);

    $rows = logRows($usual);

    expect($rows[0])->toMatchArray(['to' => '6.49', 'shop' => 'drogist.test', 'action' => $action, 'actionShop' => 'plusjevoordeel.test'])
        ->and($rows[0]['action']->label($rows[0]['actionShop']))->toBe($text);
})->with([
    'out of stock' => [['in_stock' => false], PriceChangeAction::WentOutOfStock, 'plusjevoordeel.test went out of stock.'],
    'unreadable' => [['status' => ScrapeStatus::HttpError, 'in_stock' => null], PriceChangeAction::CouldNotRead, 'DipCatch could not read plusjevoordeel.test.'],
]);

test('gives no reason when another shop simply undercuts the price', function (): void {
    $usual = priceLogProduct();
    $deal = Shop::factory()->for($usual->product()->sole())->create(['url' => 'https://deal.test/p/1']);

    segmentReadAt($usual, $usual, '6.49', 10, 5);
    segmentReadAt($deal, $deal, '3.39', 5);

    expect(logRows($usual)[0])->toMatchArray(['action' => null, 'actionShop' => null]);
});

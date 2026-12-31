<?php declare(strict_types=1);

use App\Analytics\Models\PageView;
use App\Enums\PriceDisplay;
use App\Models\PriceDropEvent;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;

it('shows the full discount and every shop on hover', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'currency' => 'EUR', 'title' => 'Crisps', 'last_notified_price' => '8.45', 'last_notified_at' => now()]);
    // Per unit on purpose: this test is about the per-unit headline.
    $product->forceFill(['price_display' => PriceDisplay::Unit])->save();
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1', 'current_price' => '1.69', 'pack_quantity' => '200.00', 'pack_unit' => 'g']);
    Shop::factory()->for($product)->create(['url' => 'https://jumbo.com/p/1', 'current_price' => '2.00', 'pack_quantity' => '200.00', 'pack_unit' => 'g', 'single_item_price' => '2.85', 'bundle_quantity' => 2, 'bundle_total_price' => '4.00']);
    Shop::factory()->for($product)->create(['url' => 'https://plus.nl/p/1', 'current_price' => '2.29', 'pack_quantity' => '200.00', 'pack_unit' => 'g', 'current_in_stock' => false]);
    Shop::factory()->for($product)->create(['url' => 'https://dirk.nl/p/1', 'current_price' => '2.49', 'pack_quantity' => '200.00', 'pack_unit' => 'g']);
    $product->refresh()->recomputeCheapestShop();
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $product->id, 'reference_price' => null, 'reference_unit_price' => '10.9500', 'new_unit_price' => '8.4500', 'comparison_unit' => 'g', 'new_price' => '1.69', 'drop_pct' => 22.8, 'currency' => 'EUR', 'fired_at' => now()]);

    $details = $this->actingAs($user)->getJson(route('app.products.card-details', $product))->assertOk()->json();
    $shops = array_column(rowsOf($details['shops']), null, 'name');

    expect($details['drop'])->toMatchArray(['percent' => 23, 'title' => 'Down per kilo', 'was' => '€10.95 /kg', 'now' => '€8.45 /kg'])
        ->and($details['drop']['since'])->toStartWith('since ')
        ->and($details['deals'])->toBe([['shop' => 'Jumbo', 'text' => '2 for €4.00 · or €2.85 each']])
        // Every shop, the fourth one too, which the card has no room for.
        ->and(array_keys($shops))->toContain('Albert Heijn', 'Jumbo', 'PLUS', 'Dirk')
        ->and($shops['Albert Heijn'])->toMatchArray(['isBestValue' => true, 'stockText' => 'In stock', 'unitPrice' => '€8.45 /kg', 'pack' => '€1.69 for 200 g'])
        ->and($shops['PLUS'])->toMatchArray(['stockText' => 'Out of stock']);
});

it('lists a shop that can no longer be read in the hover, marked as such', function (): void {
    // Only a dead shop is inactive: no code pauses a single shop.
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'currency' => 'EUR', 'title' => 'Crisps']);
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1', 'current_price' => '1.69']);
    Shop::factory()->for($product)->dead()->create(['url' => 'https://dirk.nl/p/1', 'current_price' => '1.49']);
    $product->refresh()->recomputeCheapestShop();

    $shops = $this->actingAs($user)->getJson(route('app.products.card-details', $product))->assertOk()->json('shops');

    expect(array_column(rowsOf($shops), 'stockText', 'name'))->toHaveCount(2)->toMatchArray(['Dirk' => 'Not readable']);
});

it('refuses the hover panel of a product owned by someone else', function (): void {
    $product = Product::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('app.products.card-details', $product))
        ->assertForbidden();
});

it('answers a signed-out reader with an error, not the login page', function (): void {
    $product = Product::factory()->create();

    // As card-details.js asks for it.
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => '*/*'])
        ->get(route('app.products.card-details', $product))
        ->assertUnauthorized();
});

it('does not count an opened panel as a page view', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->withHeader('User-Agent', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_5) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15')
        ->get(route('app.products.card-details', $product))
        ->assertOk();

    expect(PageView::query()->count())->toBe(0);

    $this->get(route('app.products.index'))->assertOk();

    expect(PageView::query()->count())->toBe(1);
});

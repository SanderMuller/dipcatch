<?php declare(strict_types=1);

use App\Analytics\Models\PageView;
use App\Enums\PriceDisplay;
use App\Models\PriceDropEvent;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;

it('gives each card the address of its hover panel', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->get(route('app.products.index'))
        ->assertOk()
        ->assertSee('data-card-details="' . route('app.products.card-details', $product) . '"', false);
});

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

    $html = (string) $this->actingAs($user)->get(route('app.products.card-details', $product))->assertOk()->getContent();
    $details = preg_replace('/\s+/', ' ', strip_tags($html));

    expect($details)->toContain('−23% Down per kilo · since')
        ->toContain('€10.95 /kg → €8.45 /kg')
        ->toContain('Deal Jumbo · 2 for €4.00 · or €2.85 each')
        // Every shop, the fourth one too, which the card has no room for.
        ->toMatch('/\d shops/')
        ->toMatch('/Albert Heijn Best value In stock.*€8\.45 \/kg €1\.69 for 200 g/')
        ->toContain('Dirk')
        ->toContain('Out of stock');
});

it('lists a shop that can no longer be read in the hover, marked as such', function (): void {
    // Only a dead shop is inactive: no code pauses a single shop.
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'currency' => 'EUR', 'title' => 'Crisps']);
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1', 'current_price' => '1.69']);
    Shop::factory()->for($product)->dead()->create(['url' => 'https://dirk.nl/p/1', 'current_price' => '1.49']);
    $product->refresh()->recomputeCheapestShop();

    $html = (string) $this->actingAs($user)->get(route('app.products.card-details', $product))->assertOk()->getContent();

    expect(preg_replace('/\s+/', ' ', strip_tags($html)))->toContain('2 shops')->toMatch('/Dirk Not readable/');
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

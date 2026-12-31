<?php declare(strict_types=1);

use App\Enums\CategorySource;
use App\Enums\ConsumerPriceIssue;
use App\Enums\PackExclusion;
use App\Enums\PriceDisplay;
use App\Enums\ProductCategory;
use App\Models\PriceDropEvent;
use App\Models\Product;
use App\Models\ProductCheapestHistory;
use App\Models\Shop;
use App\Models\User;
use App\Services\Drops\DropEvaluator;
use App\Services\Drops\Reference;
use App\Support\Favicon;
use App\Support\Numeric;
use App\Support\ProductMarkdown;
use App\Support\PromotionLabel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia;

function ownedProduct(User $user, ?string $title = null, ?string $cheapestPrice = null, bool $active = true): Product
{
    return Product::factory()->create([
        'user_id' => $user->id,
        'currency' => 'EUR',
        'title' => $title ?? 'Tracked product',
        'cheapest_price' => $cheapestPrice,
        'active' => $active,
    ]);
}

it('refuses a product owned by someone else', function (): void {
    $this->actingAs(User::factory()->create());
    $this->get(route('app.products.show', Product::factory()->create()))->assertNotFound();
});

it('shows the product, its price and its shops', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user, title: 'Coffee beans', cheapestPrice: '12.49');
    // `host` is derived from the URL, so setting it directly is ignored.
    Shop::factory()->for($product)->create(['url' => 'https://jumbo.com/p/1', 'current_price' => '12.49']);

    $this->actingAs($user);
    $page = openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('products/show')
        ->where('title', 'Coffee beans')
        ->where('product.title', 'Coffee beans')
        ->where('product.shopCount', 1)
        ->where('product.headline.price.text', '€12.49'));

    expect(shopRowOn($page, 'jumbo.com'))->toHaveKey('price.text', '€12.49');
});

it('links each tracked shop to a prefilled problem report', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    $shop = Shop::factory()->for($product)->create(['url' => 'https://jumbo.com/p/1']);

    $this->actingAs($user);
    expect(shopRowOn(openProductPage($product), 'jumbo.com'))
        ->toHaveKey('reportUrl', route('app.support', ['type' => 'shop_issue', 'shop_url' => $shop->url], absolute: false));
});

it('links each shop to the products page filtered on that shop', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    Shop::factory()->for($product)->create(['url' => 'https://www.webwinkel.poiesz-supermarkten.nl/p/1']);

    $this->actingAs($user);
    // The menu item links to the list with this host as its `shop` filter.
    expect(shopRowOn(openProductPage($product), 'webwinkel.poiesz-supermarkten.nl')['shop'])->toMatchArray(['host' => 'webwinkel.poiesz-supermarkten.nl']);
});

it('discloses bundle terms in headline and shop row', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user, cheapestPrice: '2.00');
    // Per unit on purpose: this test is about the per-unit headline.
    $product->forceFill(['price_display' => PriceDisplay::Unit])->save();
    $shop = Shop::factory()->for($product)->create([
        'url' => 'https://jumbo.com/p/fanta',
        'current_price' => '2.00',
        'single_item_price' => '2.85',
        'bundle_quantity' => 2,
        'bundle_total_price' => '4.00',
        'promotion_ends_at' => now()->addDays(2),
        'promotion_label' => '2 voor 4,00',
        'pack_quantity' => '1500',
        'pack_unit' => 'ml',
    ]);
    $product->forceFill(['cheapest_shop_id' => $shop->id])->save();

    $this->actingAs($user);
    $page = openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('product.headline.price.regular', '€1.90 /l')
        ->where('product.headline.deal.bundle', ['terms' => '2 for €4.00', 'regular' => '€2.85'])
        // The headline states the terms only; the row quotes the shop's page.
        ->where('product.headline.deal.source', null)
        // The deal box states the terms, so the pack line above it does not repeat them.
        ->where('shops.rows.0.deal.bundle', ['terms' => '2 for €4.00', 'regular' => '€2.85'])
        ->where('shops.rows.0.deal.source.quote', '2 voor 4,00'));

    expect(shopRowOn($page, 'jumbo.com'))->toHaveKey('price.regular', '€2.85');
});

it('states an announced bundle per unit, to compare with the other shops', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user, cheapestPrice: '17.99');
    $shop = Shop::factory()->for($product)->create([
        'url' => 'https://www.ah.nl/producten/product/wi233499/edet',
        'current_price' => '17.99',
        'single_item_price' => '17.99',
        'bundle_quantity' => 2,
        'bundle_total_price' => '14.39',
        'promotion_starts_at' => now()->addDays(2),
        'promotion_ends_at' => now()->addDays(8),
        'promotion_label' => '2 stapelen tot 60%',
        'pack_quantity' => '16',
        'pack_unit' => 'piece',
    ]);
    $product->forceFill(['cheapest_shop_id' => $shop->id])->save();

    $this->actingAs($user);
    // 14.39 for two packs of 16: 7.195 a pack, so €0.4497 a roll.
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('shops.rows.0.deal.upcoming.unitPrice', ['text' => 'In the deal: €0.4497 /piece', 'estimated' => false]));
});

it('marks an announced bundle per unit as estimated when the size comes from the other shops', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user, 'Protein bars');
    piecePacks($product, ['first.nl' => ['24.00', '12.00'], 'second.nl' => ['25.00', '12.00']]);
    Shop::factory()->for($product)->create([
        'url' => 'https://estimate.nl/p/1',
        'currency' => 'EUR',
        'current_price' => '23.99',
        'current_in_stock' => true,
        'single_item_price' => '23.99',
        'bundle_quantity' => 2,
        'bundle_total_price' => '36.00',
        'promotion_starts_at' => now()->addDays(2),
        'promotion_ends_at' => now()->addDays(8),
    ]);

    $this->actingAs($user);
    // 36.00 for two packs of 12: €1.50 a bar.
    expect(shopRowOn(openProductPage($product), 'estimate.nl'))
        ->toHaveKey('deal.upcoming.unitPrice', ['text' => 'In the deal: €1.50 /piece', 'estimated' => true]);
});

it('adds no deal price per unit to a bundle that runs', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user, cheapestPrice: '2.00');
    Shop::factory()->for($product)->create([
        'url' => 'https://jumbo.com/p/fanta',
        'current_price' => '2.00',
        'single_item_price' => '2.85',
        'bundle_quantity' => 2,
        'bundle_total_price' => '4.00',
        'promotion_ends_at' => now()->addDays(2),
        'pack_quantity' => '1500',
        'pack_unit' => 'ml',
    ]);

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('shops.rows.0.deal.bundle.terms', '2 for €4.00')
        ->where('shops.rows.0.deal.upcoming', null));
});

it('shows how far a deal puts the best value below the regular price', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user, cheapestPrice: '2.00');
    // Per unit on purpose: this test is about the per-unit headline.
    $product->forceFill(['price_display' => PriceDisplay::Unit])->save();
    $shop = Shop::factory()->for($product)->create([
        'url' => 'https://jumbo.com/p/fanta',
        'current_price' => '2.00',
        'single_item_price' => '2.85',
        'bundle_quantity' => 2,
        'bundle_total_price' => '4.00',
        'promotion_ends_at' => now()->addDays(2),
        'pack_quantity' => '1500',
        'pack_unit' => 'ml',
    ]);
    $product->forceFill(['cheapest_shop_id' => $shop->id])->save();

    $this->actingAs($user);
    // €1.33 /l on the deal against €1.90 /l for one bottle at the regular price.
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('product.headline.change', ['kind' => 'below-regular', 'label' => 'below the regular price', 'percent' => 30]));
});

it('shows the drop an alert fired on in the price box', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user, cheapestPrice: '8.00');
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1', 'current_price' => '8.00', 'currency' => 'EUR']);
    $product->refresh()->recomputeCheapestShop();
    $product->forceFill(['last_notified_price' => '8.00', 'last_notified_unit' => null])->save();

    PriceDropEvent::factory()->for($product)->create([
        'user_id' => $user->id,
        'currency' => 'EUR',
        'reference_price' => '10.00',
        'comparison_unit' => null,
        'drop_pct' => '20.0',
        'fired_at' => now(),
    ]);

    $this->actingAs($user);
    // 8.00 a pack against the 10.00 the alert fired from.
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('product.headline.change', ['kind' => 'drop', 'label' => 'Was €10.00', 'percent' => 20]));
});

it('says there is no drop when the best value has no regular price beside it', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user, cheapestPrice: '2.00');
    $shop = Shop::factory()->for($product)->create([
        'url' => 'https://jumbo.com/p/fanta',
        'current_price' => '2.00',
        'pack_quantity' => '1500',
        'pack_unit' => 'ml',
    ]);
    $product->forceFill(['cheapest_shop_id' => $shop->id])->save();

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('shops.rows.0.unitPrice.text', '€1.33 /l')
        ->where('product.headline.change', null));
});

it('warns about an ended bundle in the headline and shop row', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user, cheapestPrice: '2.00');
    $shop = Shop::factory()->for($product)->create([
        'url' => 'https://jumbo.com/p/fanta',
        'current_price' => '2.00',
        'single_item_price' => '2.85',
        'bundle_quantity' => 2,
        'bundle_total_price' => '4.00',
        'promotion_ends_at' => now()->subDay(),
        'promotion_label' => '2 voor 4,00',
    ]);
    $product->forceFill(['cheapest_shop_id' => $shop->id])->save();

    $this->actingAs($user);
    $deadline = PromotionLabel::short($shop);

    expect($deadline)->not->toBeNull();

    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('product.headline.deal.deadline', $deadline)
        ->where('shops.rows.0.deal.source.deadline', $deadline));
});

it('pauses and resumes', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user, active: true);

    $this->actingAs($user);
    $this->patch(route('app.products.tracking', $product), ['active' => false])->assertRedirect();
    expect($product->fresh()?->active)->toBeFalse();

    $this->patch(route('app.products.tracking', $product), ['active' => true])->assertRedirect();
    expect($product->fresh()?->active)->toBeTrue();
});

it('shows the tracking state on the pill that toggles it', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user, active: true);

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('product.active', true));

    $this->patch(route('app.products.tracking', $product), ['active' => false]);

    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('product.active', false));
});

it('shows whether the product has a public link', function (): void {
    $user = User::factory()->create();
    subscribeUser($user);
    $product = ownedProduct($user);

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('sharing', ['url' => null, 'canShare' => true]));

    $this->post(route('app.products.share-link.store', $product));
    $url = $product->refresh()->publicShareUrl();

    expect($url)->not->toBeNull();
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('sharing.url', $url));

    $this->delete(route('app.products.share-link.destroy', $product), ['url' => $url]);

    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('sharing.url', null));
});

it('shows a shop the add-shop form just added, without a page reload', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user, cheapestPrice: '12.49');
    Shop::factory()->for($product)->create(['url' => 'https://jumbo.com/p/1', 'current_price' => '12.49']);

    $this->actingAs($user);
    openProductPage($product)->assertInertia(function (AssertableInertia $page) use ($product): void {
        $page->has('shops.rows', 1);

        // What the add-shop form stores: the shop and the recompute that follows it.
        Shop::factory()->for($product)->create(['url' => 'https://picnic.nl/p/9', 'current_price' => '9.99']);
        $product->recomputeCheapestShop();

        // The form asks for the page's props again. The headline reads
        // `cheapest_shop_id`, so it proves that the product is fresh too.
        $page->reloadOnly(['product', 'shops'], fn (AssertableInertia $reload): AssertableInertia => $reload
            ->has('shops.rows', 2)
            ->where('shops.rows.0.shop.host', 'picnic.nl')
            ->where('shops.rows.0.price.text', '€9.99')
            ->where('product.headline.shop.href', 'https://picnic.nl/p/9'));
    });
});

it('opens the add-shop disclosure when the page is asked to', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);

    $this->actingAs($user);
    openProductPage($product, ['add-shop' => '1'])->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('addShop', ['open' => true, 'start' => null]));
});

it('checks a suggested shop on arrival, so its comparison is open when the page paints', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);

    $this->actingAs($user);
    openProductPage($product, ['add-shop' => 1, 'suggest' => 'https://www.jumbo.com/producten/x-1', 'finding' => '7'])
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('addShop', ['open' => true, 'start' => ['url' => 'https://www.jumbo.com/producten/x-1', 'findingId' => 7]]));
});

it('ignores a suggested address that is not a web page', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);

    $this->actingAs($user);
    openProductPage($product, ['add-shop' => 1, 'suggest' => 'javascript:alert(1)', 'finding' => '7'])
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('addShop', ['open' => true, 'start' => null]));
});

it('leaves the add-shop disclosure closed without that request', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('addShop.open', false));
});

it('replaces the add-shop form with the limit callout when the added shop fills the plan', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    Shop::factory()->count(3)->for($product)->create();

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('shops.canAdd', true));

    Shop::factory()->for($product)->create();

    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('shops.canAdd', false)
        ->where('shops.limit', 4)
        ->where('product.shopCount', 4)
        // Each suggestion would end at the same refusal.
        ->loadDeferredProps(fn (AssertableInertia $reload): AssertableInertia => $reload->where('shopSuggestions', null)));
});

it('links the cheapest and best-value shops out to the shop itself', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);

    // Cheapest on the sticker, worst per gram — so the two tiles name
    // different shops and one cannot satisfy both assertions.
    $cheapest = Shop::factory()->for($product)->create([
        'url' => 'https://picnic.nl/p/9',
        'current_price' => '5.00',
        'pack_quantity' => '100.00',
        'pack_unit' => 'g',
    ]);
    Shop::factory()->for($product)->create([
        'url' => 'https://jumbo.com/p/9',
        'current_price' => '8.00',
        'pack_quantity' => '400.00',
        'pack_unit' => 'g',
    ]);
    $product->recomputeCheapestShop();

    expect($product->fresh()?->cheapest_shop_id)->toBe($cheapest->id)
        ->and($product->fresh()?->bestValueShop()?->host)->toBe('jumbo.com');

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('product.headline.shop.href', 'https://jumbo.com/p/9')
        ->where('product.headline.lowest.shop.href', 'https://picnic.nl/p/9')
        ->where('product.headline.lowest.shop.rel', 'noopener noreferrer')
        ->where('product.headline.lowest.shop.name', 'picnic.nl')
        ->where('product.headline.lowest.shop.favicon', Favicon::url($cheapest->host)));
});

it('links every tracked shop row out to the shop itself', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    Shop::factory()->for($product)->create(['url' => 'https://picnic.nl/p/9', 'current_price' => '5.00']);
    Shop::factory()->for($product)->create(['url' => 'https://jumbo.com/p/9', 'current_price' => '8.00', 'notes' => 'Free delivery over €35']);

    $this->actingAs($user);
    $page = openProductPage($product);

    expect(shopRowOn($page, 'picnic.nl'))
        ->toHaveKey('shop.href', 'https://picnic.nl/p/9')
        ->toHaveKey('notes', null)
        ->and(shopRowOn($page, 'jumbo.com'))
        ->toHaveKey('shop.href', 'https://jumbo.com/p/9')
        ->toHaveKey('shop.rel', 'noopener noreferrer')
        ->toHaveKey('shop.favicon', Favicon::url('jumbo.com'))
        ->toHaveKey('notes', 'Free delivery over €35');
});

it('removes a shop and recomputes the cheapest offer', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    $cheap = Shop::factory()->for($product)->create(['current_price' => '5.00', 'url' => 'https://a.test/p']);
    Shop::factory()->for($product)->create(['current_price' => '9.00', 'url' => 'https://b.test/p']);

    $product->recomputeCheapestShop();
    expect($product->fresh()?->cheapest_shop_id)->toBe($cheap->id);

    $this->actingAs($user);

    $this->delete(route('app.products.shops.destroy', [$product, $cheap]))->assertRedirect();

    // Removing the cheapest offer must move the product on, not leave it
    // pointing at a row that no longer exists.
    expect(Shop::query()->find($cheap->id))->toBeNull()
        ->and($product->fresh()?->cheapest_shop_id)->not->toBe($cheap->id);
});

/**
 * Two shops that disagree on the size, so the third one, whose page states
 * none, borrows nothing and reads "Pack size unknown".
 *
 * @return array{0: User, 1: Product, 2: Shop}
 */
function productWithUnsizedShop(): array
{
    $user = User::factory()->create();
    $product = ownedProduct($user);
    Shop::factory()->for($product)->create(['url' => 'https://a.test/p', 'current_price' => '2.00', 'pack_quantity' => '100.00', 'pack_unit' => 'g']);
    Shop::factory()->for($product)->create(['url' => 'https://b.test/p', 'current_price' => '3.00', 'pack_quantity' => '200.00', 'pack_unit' => 'g']);
    $unsized = Shop::factory()->for($product)->create(['url' => 'https://c.test/p', 'current_price' => '2.50']);
    $product->refresh()->recomputeCheapestShop();

    return [$user, $product->refresh(), $unsized];
}

it('asks how much is in the pack at a shop whose size is unknown, and compares it per unit once told', function (): void {
    [$user, $product, $unsized] = productWithUnsizedShop();
    $this->actingAs($user);
    $row = shopRowOn(openProductPage($product), 'c.test');

    expect($row)->toHaveKey('asksPackSize', true)
        ->toHaveKey('unitPrice.text', PackExclusion::SizeUnknown->label())
        ->toHaveKey('ownSize', ['amount' => '', 'unit' => 'g']);

    $this->patch(route('app.products.shops.pack-size', [$product, $unsized]), ['amount' => '150', 'unit' => 'g'])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('message', 'Size saved.');

    expect(shopRowOn(openProductPage($product), 'c.test'))
        ->toHaveKey('asksPackSize', false)
        ->toHaveKey('unitPrice.text', '€16.67 /kg')
        ->and($unsized->refresh()->owner_pack_quantity)
        ->toBe('150.00')
        ->and($unsized->owner_pack_unit)
        ->toBe('g');
});

it('asks for the size on a product where no shop states one', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    $shop = Shop::factory()->for($product)->create(['url' => 'https://a.test/p', 'current_price' => '2.00']);
    $product->refresh()->recomputeCheapestShop();
    $this->actingAs($user);
    expect(shopRowOn(openProductPage($product), 'a.test'))->toHaveKey('asksPackSize', true)->toHaveKey('perUnit', false);

    $this->patch(route('app.products.shops.pack-size', [$product, $shop]), ['amount' => '500', 'unit' => 'g'])->assertSessionHasNoErrors();

    expect(shopRowOn(openProductPage($product), 'a.test'))->toHaveKey('asksPackSize', false)
        ->and($shop->refresh()->owner_pack_quantity)->toBe('500.00');
});

it('does not ask for a size on a shop whose price nobody here pays', function (): void {
    [$user, $product, $unsized] = productWithUnsizedShop();
    $unsized->forceFill(['consumer_price_issue' => ConsumerPriceIssue::ExcludesVat, 'consumer_price_note' => 'excl. btw'])->save();
    $this->actingAs($user);
    $page = openProductPage($product);

    expect(shopRowOn($page, 'c.test'))->toHaveKey('asksPackSize', false);
});

it('saves a count picked from the unit list, with the unit the product compares in already chosen', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    Shop::factory()->for($product)->create(['url' => 'https://a.test/p', 'current_price' => '22.77', 'pack_quantity' => '100.00', 'pack_unit' => 'piece']);
    Shop::factory()->for($product)->create(['url' => 'https://b.test/p', 'current_price' => '9.00', 'pack_quantity' => '40.00', 'pack_unit' => 'piece']);
    $unsized = Shop::factory()->for($product)->create(['url' => 'https://c.test/p', 'current_price' => '10.26']);
    $product->refresh()->recomputeCheapestShop();
    $this->actingAs($user);
    expect(shopRowOn(openProductPage($product), 'c.test'))->toHaveKey('ownSize.unit', 'pieces');

    $this->patch(route('app.products.shops.pack-size', [$product, $unsized]), ['amount' => '36', 'unit' => 'pieces'])->assertSessionHasNoErrors();

    expect($unsized->refresh()->owner_pack_quantity)->toBe('36.00')
        ->and($unsized->owner_pack_unit)->toBe('piece');
});

it('reads a decimal comma and a larger unit', function (): void {
    [$user, $product, $unsized] = productWithUnsizedShop();
    $this->actingAs($user);
    $this->patch(route('app.products.shops.pack-size', [$product, $unsized]), ['amount' => '1,5', 'unit' => 'kg'])->assertSessionHasNoErrors();

    expect($unsized->refresh()->owner_pack_quantity)->toBe('1500.00')
        ->and($unsized->owner_pack_unit)->toBe('g');
});

it('refuses an amount that is not a number', function (): void {
    [$user, $product, $unsized] = productWithUnsizedShop();
    $this->actingAs($user);
    $this->patch(route('app.products.shops.pack-size', [$product, $unsized]), ['amount' => 'a box', 'unit' => 'g'])
        ->assertSessionHasErrors(['amount' => 'Enter a number, such as 660 or 1.5.']);

    expect($unsized->refresh()->owner_pack_quantity)->toBeNull();
});

it('loads the size the owner stated into the panel, and removes it when the field is emptied', function (): void {
    [$user, $product, $unsized] = productWithUnsizedShop();
    $unsized->forceFill(['owner_pack_quantity' => '150.00', 'owner_pack_unit' => 'g'])->save();
    $this->actingAs($user);
    expect(shopRowOn(openProductPage($product), 'c.test'))->toHaveKey('ownSize', ['amount' => '150', 'unit' => 'g']);

    $this->patch(route('app.products.shops.pack-size', [$product, $unsized]), ['amount' => '', 'unit' => 'g'])
        ->assertInertiaFlash('message', 'Your size removed.');

    expect($unsized->refresh()->owner_pack_quantity)->toBeNull();
});

it('keeps the owner size exact when the panel is saved unchanged', function (string $quantity, string $unit, string $amount, string $field): void {
    [$user, $product, $unsized] = productWithUnsizedShop();
    $unsized->forceFill(['owner_pack_quantity' => $quantity, 'owner_pack_unit' => $unit])->save();
    $this->actingAs($user);
    $size = shopRowOn(openProductPage($product), 'c.test')['ownSize'];

    expect($size)->toBe(['amount' => $amount, 'unit' => $field]);

    $this->patch(route('app.products.shops.pack-size', [$product, $unsized]), is_array($size) ? $size : [])->assertSessionHasNoErrors();

    expect($unsized->refresh()->owner_pack_quantity)->toBe($quantity)
        ->and($unsized->owner_pack_unit)->toBe($unit);
})->with([
    'grams over a kilo' => ['1234.00', 'g', '1234', 'g'],
    'millilitres over a litre' => ['1500.50', 'ml', '1500.5', 'ml'],
    'pieces' => ['4.00', 'piece', '4', 'pieces'],
]);

it('empties the size field when a new link drops the owner size', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    $shop = Shop::factory()->for($product)->create([
        'url' => 'https://shop.example.com/p/1',
        'current_price' => '5.00',
        'owner_pack_quantity' => '150.00',
        'owner_pack_unit' => 'g',
    ]);

    RateLimiter::clear('dipcatch:fetcher:host:shop.example.com');
    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/p/2' => Http::response(jsonLdPage('9.00'), 200, ['Content-Type' => 'text/html']),
    ]);
    $this->actingAs($user);
    expect(shopRowOn(openProductPage($product), 'shop.example.com'))->toHaveKey('ownSize.amount', '150');

    $this->patch(route('app.products.shops.url', [$product, $shop]), ['url' => 'https://shop.example.com/p/2']);

    expect(shopRowOn(openProductPage($product), 'shop.example.com'))->toHaveKey('ownSize.amount', '')
        ->and($shop->refresh()->owner_pack_quantity)->toBeNull();
});

it('checks the price again when the same link is saved, and keeps the owner size', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    $shop = Shop::factory()->for($product)->create([
        'url' => 'https://shop.example.com/p/1',
        'current_price' => '5.00',
        'owner_pack_quantity' => '150.00',
        'owner_pack_unit' => 'g',
    ]);

    RateLimiter::clear('dipcatch:fetcher:host:shop.example.com');
    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/p/1' => Http::response(jsonLdPage('4.00'), 200, ['Content-Type' => 'text/html']),
    ]);
    $this->actingAs($user);
    $this->patch(route('app.products.shops.url', [$product, $shop]), ['url' => 'https://shop.example.com/p/1'])
        ->assertInertiaFlash('message', 'Price re-checked');

    expect($shop->refresh()->current_price)->toBe('4.00')
        ->and($shop->owner_pack_quantity)->toBe('150.00');
});

it('refuses a link it cannot use, and keeps the one it has', function (string $url, string $message): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    $shop = Shop::factory()->for($product)->create(['url' => 'https://shop.example.com/p/1', 'current_price' => '5.00']);
    Shop::factory()->for($product)->create(['url' => 'https://other.example.com/p/9']);
    Http::fake();

    $this->actingAs($user)
        ->patch(route('app.products.shops.url', [$product, $shop]), ['url' => $url])
        ->assertInertiaFlash('message', $message);

    expect($shop->refresh())->url->toBe('https://shop.example.com/p/1')->current_price->toBe('5.00');
    Http::assertNothingSent();
})->with([
    'no address' => ['https://', 'That URL is not valid'],
    'nothing' => ['', 'That URL is not valid'],
    'the link of another shop' => ['https://other.example.com/p/9', 'Another shop for this product already uses that URL'],
]);

it('does not ask for a size the shop page states itself', function (): void {
    [$user, $product] = productWithUnsizedShop();
    $this->actingAs($user);
    expect(shopRowOn(openProductPage($product), 'a.test'))
        ->toHaveKey('ownSize', null)
        ->toHaveKey('asksPackSize', false);
});

it('refuses to remove a shop belonging to someone else', function (): void {
    $user = User::factory()->create();
    ownedProduct($user);
    $theirs = Shop::factory()->create();

    $this->actingAs($user);
    $this->delete(route('app.products.shops.destroy', [ownedProduct($user), $theirs]))->assertNotFound();
    $this->delete(route('app.products.shops.destroy', [$theirs->product_id, $theirs]))->assertNotFound();

    expect(Shop::query()->find($theirs->id))->not->toBeNull();
});

it('offers a free account only the ranges it may read', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('history.range', '90')
        ->where('history.ranges', [
            ['value' => '30', 'label' => 'Last 30 days', 'short' => '1M'],
            ['value' => '90', 'label' => 'Last 90 days', 'short' => '3M'],
        ]));
});

it('clamps a forged range to the plan ceiling', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    $shop = Shop::factory()->for($product)->create();

    // Older than the free 90-day window.
    ProductCheapestHistory::create([
        'product_id' => $product->id,
        'cheapest_shop_id' => $shop->id,
        'cheapest_price' => '99.99',
        'started_at' => CarbonImmutable::now()->subDays(200),
        'ended_at' => CarbonImmutable::now()->subDays(150),
    ]);

    $this->actingAs($user);
    // The range comes from the address, so the menu is not the enforcement
    // point: the clamp is.
    expect(openProductPage($product, ['range' => 'all'])->inertiaProps('history.rows'))->toBe([]);
});

it('keeps quiet about the history limit while the product history fits the plan', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);
    openProductPage(ownedProduct($user))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('history.notice', null));
});

it('renders a product with no shops and no history', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);
    openProductPage(ownedProduct($user))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('shops.rows', [])
        ->where('history.rows', [])
        ->where('product.headline.shop', null));
});

it('charts the best value per unit first, with the pack price one switch away', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    $shop = Shop::factory()->for($product)->create(['pack_quantity' => '800.00', 'pack_unit' => 'piece']);

    ProductCheapestHistory::factory()->for($product)->create([
        'cheapest_shop_id' => $shop->id,
        'best_value_shop_id' => $shop->id,
        'cheapest_price' => '21.99',
        'pack_quantity' => '800.00',
        'pack_unit' => 'piece',
        'started_at' => now()->subDays(5),
        'ended_at' => null,
    ]);

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('history.basis', 'unit')
        ->where('history.perUnit', 'per piece')
        ->where('history.lines.unit.now.text', '€0.0275 per piece')
        ->where('history.lines.price.now.text', '€21.99'));
});

it('opens on the pack price when the current price has no pack size', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    $shop = Shop::factory()->for($product)->create();

    ProductCheapestHistory::factory()->for($product)->create([
        'cheapest_shop_id' => $shop->id,
        'cheapest_price' => '21.99',
        'pack_quantity' => '800.00',
        'pack_unit' => 'piece',
        'started_at' => now()->subDays(10),
        'ended_at' => now()->subDays(5),
    ]);
    ProductCheapestHistory::factory()->for($product)->create([
        'cheapest_shop_id' => $shop->id,
        'cheapest_price' => '19.99',
        'started_at' => now()->subDays(5),
        'ended_at' => null,
    ]);

    $this->actingAs($user);
    // The per-unit line would end in a gap today, so the switch starts on the pack price.
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('history.basis', 'price')
        ->has('history.lines.unit.ticks'));
});

it('opens on the pack price while the per-unit line is too short to read', function (): void {
    // A pack size that appeared at the last check: a month on the pack price,
    // then an hour with a size. The per-unit line would be one dot.
    $user = User::factory()->create();
    $product = ownedProduct($user);
    $shop = Shop::factory()->for($product)->create();

    ProductCheapestHistory::factory()->for($product)->create([
        'cheapest_shop_id' => $shop->id,
        'cheapest_price' => '1.50',
        'started_at' => now()->subDays(25),
        'ended_at' => now()->subHour(),
    ]);
    ProductCheapestHistory::factory()->for($product)->create([
        'cheapest_shop_id' => $shop->id,
        'cheapest_price' => '1.50',
        'best_value_shop_id' => $shop->id,
        'best_value_price' => '1.50',
        'pack_quantity' => '75.00',
        'pack_unit' => 'g',
        'started_at' => now()->subHour(),
        'ended_at' => null,
    ]);

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('history.basis', 'price')
        ->has('history.lines.unit.ticks'));
});

it('charts the pack price alone when no pack size is known', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    $shop = Shop::factory()->for($product)->create(['pack_quantity' => null, 'pack_unit' => null]);

    ProductCheapestHistory::factory()->for($product)->create([
        'cheapest_shop_id' => $shop->id,
        'cheapest_price' => '2.19',
        'started_at' => now()->subDays(5),
        'ended_at' => null,
    ]);

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('history.basis', 'price')
        ->where('history.perUnit', null)
        ->where('history.lines.unit', null)
        ->where('history.lines.price.now.text', '€2.19'));
});

it('stops advertising the old price when the re-check is rate limited', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    $rival = Shop::factory()->for($product)->create([
        'url' => 'https://rival.example.com/p/1',
        'current_price' => '12.00',
    ]);
    $repointed = Shop::factory()->for($product)->create([
        'url' => 'https://shop.example.com/p/1',
        'current_price' => '5.00',
    ]);

    $product->recomputeCheapestShop();
    expect($product->cheapest_shop_id)->toBe($repointed->id);

    // A 429 makes the sync re-check give up before it writes a price, so the
    // component's own recompute is the only one that runs.
    RateLimiter::clear('dipcatch:fetcher:host:shop.example.com');
    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/p/2' => Http::response('slow down', 429, ['Retry-After' => '120']),
    ]);

    $this->actingAs($user);

    $this->patch(route('app.products.shops.url', [$product, $repointed]), ['url' => 'https://shop.example.com/p/2'])
        ->assertInertiaFlash('message', 'Shop URL updated. The shop was too busy to read now, so the price follows with the next scheduled check.');

    expect($repointed->refresh()->current_price)->toBeNull()
        ->and($product->refresh()->cheapest_shop_id)->toBe($rival->id)
        ->and((string) $product->cheapest_price)->toBe('12.00')
        ->and(PriceDropEvent::query()->count())->toBe(0);
});

it('reports the new price when the re-check does read the page', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    $shop = Shop::factory()->for($product)->create([
        'url' => 'https://shop.example.com/p/1',
        'current_price' => '5.00',
    ]);

    RateLimiter::clear('dipcatch:fetcher:host:shop.example.com');
    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/p/2' => Http::response(jsonLdPage('9.00'), 200, ['Content-Type' => 'text/html']),
    ]);

    $this->actingAs($user);

    $this->patch(route('app.products.shops.url', [$product, $shop]), ['url' => 'https://shop.example.com/p/2'])
        ->assertInertiaFlash('message', 'Shop URL updated and price re-checked');

    expect((string) $shop->refresh()->current_price)->toBe('9.00')
        ->and($shop->last_success_at)->not->toBeNull();
});

it('says the new page could not be read when the re-check fails', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    $shop = Shop::factory()->for($product)->create([
        'url' => 'https://shop.example.com/p/1',
        'current_price' => '5.00',
    ]);

    RateLimiter::clear('dipcatch:fetcher:host:shop.example.com');
    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/p/2' => Http::response('gone', 404),
    ]);

    $this->actingAs($user);

    $this->patch(route('app.products.shops.url', [$product, $shop]), ['url' => 'https://shop.example.com/p/2'])
        ->assertInertiaFlash('message', 'Shop URL updated, but no price could be read from the new page. Check that the link opens the product itself.');

    expect($shop->refresh()->current_price)->toBeNull();
});

it('shows the category as a badge that links to the list filtered on it', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->categorised(ProductCategory::CoffeeTea)->create(['user_id' => $user->id, 'currency' => 'EUR']);

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('product.category', ['value' => 'food.coffee_tea', 'label' => 'Coffee & tea']));
});

it('says a product has no category, and links to the others without one', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('product.category', null)
        ->where('product.categorising', false));
});

it('shows why a shop carries no unit price, and marks an inherited size', function (): void {
    // Section 6 of the spec: a shop outside the unit comparison is present,
    // priced, and says which fact is missing — never silently absent.
    $user = User::factory()->create();
    $product = ownedProduct($user, title: 'Protein bars');

    foreach ([
        ['host' => 'ah.nl', 'price' => '22.00', 'quantity' => '660.00', 'unit' => 'g'],
        ['host' => 'jumbo.com', 'price' => '23.00', 'quantity' => '660.00', 'unit' => 'g'],
        ['host' => 'fitnesscandy.nl', 'price' => '18.00', 'quantity' => '12.00', 'unit' => 'piece'],
        ['host' => 'barebells.nl', 'price' => '21.00', 'quantity' => null, 'unit' => null],
    ] as $row) {
        Shop::factory()->for($product)->create(['url' => 'https://' . $row['host'] . '/p/1'])
            ->forceFill([
                'currency' => 'EUR',
                'current_price' => $row['price'],
                'current_in_stock' => true,
                'pack_quantity' => $row['quantity'],
                'pack_unit' => $row['unit'],
            ])->save();
    }

    $this->actingAs($user);
    $page = openProductPage($product);

    expect(shopRowOn($page, 'fitnesscandy.nl'))
        ->toHaveKey('unitPrice.text', 'Sold by the piece — no item size to compare')
        ->and(shopRowOn($page, 'barebells.nl'))
        ->toHaveKey('unitPrice.badge.label', 'estimated');
});

it('dates the price by when it was last read, not by the last attempt', function (): void {
    // `last_checked_at` is stamped by every attempt, a failed one included, so a
    // shop failing for a week showed "2 hours ago" beside a week-old price. The
    // price simply stopped moving and looked current while it did — the same
    // silent failure the unit comparison had to have removed from it.
    $user = User::factory()->create();
    $product = ownedProduct($user, title: 'Coffee beans');

    Shop::factory()->for($product)->create(['url' => 'https://failing.nl/p/1'])
        ->forceFill([
            'currency' => 'EUR',
            'current_price' => '12.49',
            'last_success_at' => now()->subDays(8),
            'last_checked_at' => now()->subHours(2),
            'consecutive_failures' => 5,
        ])->save();

    $this->actingAs($user);
    expect(shopRowOn(openProductPage($product), 'failing.nl'))
        ->toHaveKey('freshness.state', 'failing')
        ->toHaveKey('freshness.text', 'read 1 week ago, failing since');
});

it('shows a healthy shop the age of its price', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user, title: 'Coffee beans');

    Shop::factory()->for($product)->create(['url' => 'https://healthy.nl/p/1'])
        ->forceFill([
            'currency' => 'EUR',
            'current_price' => '12.49',
            'last_success_at' => now()->subHours(3),
            'last_checked_at' => now()->subHours(3),
            'consecutive_failures' => 0,
        ])->save();

    $this->actingAs($user);
    expect(shopRowOn(openProductPage($product), 'healthy.nl'))
        ->toHaveKey('freshness.state', 'fresh')
        ->toHaveKey('freshness.text', '3 hours ago');
});

it('says a shop has never been read rather than showing nothing', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user, title: 'Coffee beans');

    Shop::factory()->for($product)->create(['url' => 'https://new.nl/p/1'])
        ->forceFill([
            'currency' => 'EUR', 'current_price' => null,
            'last_success_at' => null, 'last_checked_at' => now(), 'consecutive_failures' => 2,
        ])->save();

    $this->actingAs($user);
    expect(shopRowOn(openProductPage($product), 'new.nl'))->toHaveKey('freshness.text', 'never read');
});

/**
 * A product whose cheapest shop sells a small pack and whose best value
 * is a bigger pack elsewhere.
 */
function smallPackCheapest(User $user, string $bigPackPrice): Product
{
    $product = ownedProduct($user);
    $small = Shop::factory()->for($product)->create([
        'url' => 'https://dirk.nl/p/sticks', 'currency' => 'EUR', 'current_price' => '2.55',
        'pack_quantity' => '8.00', 'pack_unit' => 'piece',
    ]);
    Shop::factory()->for($product)->create([
        'url' => 'https://jumbo.com/p/sticks', 'currency' => 'EUR', 'current_price' => $bigPackPrice,
        'pack_quantity' => '30.00', 'pack_unit' => 'piece',
    ]);
    $product->forceFill(['cheapest_shop_id' => $small->id, 'cheapest_price' => '2.55'])->save();

    return $product->refresh();
}

it('notes how much more per unit the lowest pack price costs', function (): void {
    $user = User::factory()->create();
    // €0.32 a piece against €0.22 a piece: 45% more.
    $product = smallPackCheapest($user, '6.60');

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('product.headline.lowest.line', '€2.55 for 8 pieces')
        ->where('product.headline.lowest.costsMore', 'That is 45% more per piece than the best value.')
        ->where('product.headline.shop.host', 'jumbo.com'));
});

it('notes a small gap the same way', function (): void {
    $user = User::factory()->create();
    // €0.32 a piece against €0.30 a piece: about 6% more.
    $product = smallPackCheapest($user, '9.00');

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('product.headline.lowest.costsMore', 'That is 6% more per piece than the best value.'));
});

it('does not warn when the best price is also the best value', function (): void {
    $user = User::factory()->create();
    // €0.32 a piece against €0.40 a piece: the small pack wins both.
    $product = smallPackCheapest($user, '12.00');

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('product.headline.lowest', null));
});

it('lists the tracked shops cheapest per unit first, then the shops outside the comparison', function (): void {
    // The vissticks shape: dirk has the lowest pack price and the highest price per kilo.
    $user = User::factory()->create();
    $product = ownedProduct($user);
    Shop::factory()->for($product)->create(['url' => 'https://dirk.nl/p/1', 'current_price' => '2.55', 'pack_quantity' => '240.00', 'pack_unit' => 'g']);
    Shop::factory()->for($product)->create(['url' => 'https://jumbo.com/p/1', 'current_price' => '6.15', 'pack_quantity' => '840.00', 'pack_unit' => 'g']);
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1', 'current_price' => '6.59', 'pack_quantity' => '30.00', 'pack_unit' => 'piece']);
    $product->refresh()->recomputeCheapestShop();

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->has('shops.rows', 3)
        ->where('shops.rows.0.unitPrice.text', '€7.32 /kg')
        ->where('shops.rows.1.unitPrice.text', '€10.62 /kg')
        ->where('shops.rows.2.pack.line.text', '€6.59 for 30 pieces'));
});

it('leads with the pack price when no shop states a pack size', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user, cheapestPrice: '11.95');
    $shop = Shop::factory()->for($product)->create(['url' => 'https://bol.com/p/1', 'current_price' => '11.95', 'pack_quantity' => null, 'pack_unit' => null]);
    $product->forceFill(['cheapest_shop_id' => $shop->id])->save();

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('product.headline.perUnit', false)
        ->where('product.headline.price.text', '€11.95')
        ->where('product.headline.pack', null));
});

it('leads each shop row with its price per unit, and an excluded shop with its reason', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    // Per unit on purpose: this test is about the per-unit headline.
    $product->forceFill(['price_display' => PriceDisplay::Unit])->save();
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1', 'current_price' => '4.99', 'pack_quantity' => '660.00', 'pack_unit' => 'g']);
    Shop::factory()->for($product)->create(['url' => 'https://jumbo.com/p/1', 'current_price' => '5.49', 'pack_quantity' => '660.00', 'pack_unit' => 'g']);
    Shop::factory()->for($product)->create(['url' => 'https://fitnesscandy.nl/p/1', 'current_price' => '3.00', 'pack_quantity' => '12.00', 'pack_unit' => 'piece']);
    $product->refresh()->recomputeCheapestShop();

    $this->actingAs($user);
    $page = openProductPage($product);

    expect($page->inertiaProps('shops.priceLabel'))->toBe('Price per kilo')
        ->and(shopRowOn($page, 'ah.nl'))
        ->toHaveKey('unitPrice.text', '€7.56 /kg')
        ->toHaveKey('isBestValue', true)
        ->toHaveKey('pack.line.text', '€4.99 for 660 g')
        // Excluded from the per-kilo comparison: its reason, then its own pack.
        ->and(shopRowOn($page, 'fitnesscandy.nl'))
        ->toHaveKey('unitPrice.text', PackExclusion::SoldByThePiece->label())
        ->toHaveKey('pack.line.text', '€3.00 for 12 pieces')
        ->toHaveKey('pack.line.aside', null);
});

it('gives each tracked shop its pack size, and a dash when none is known', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1', 'current_price' => '4.99', 'pack_quantity' => '660.00', 'pack_unit' => 'g']);
    Shop::factory()->for($product)->create(['url' => 'https://bol.com/p/1', 'current_price' => '11.95', 'pack_quantity' => null, 'pack_unit' => null]);
    $product->refresh()->recomputeCheapestShop();

    $this->actingAs($user);
    $page = openProductPage($product);

    expect(shopRowOn($page, 'ah.nl'))->toHaveKey('packSize', '660 g')
        ->and(shopRowOn($page, 'bol.com'))->toHaveKey('packSize', null);
});

it('marks the best-value shop in the comparison table', function (): void {
    // The vissticks shape: dirk has the lowest pack price, jumbo the best value.
    $user = User::factory()->create();
    $product = ownedProduct($user);
    Shop::factory()->for($product)->create(['url' => 'https://dirk.nl/p/1', 'current_price' => '2.55', 'pack_quantity' => '240.00', 'pack_unit' => 'g']);
    Shop::factory()->for($product)->create(['url' => 'https://jumbo.com/p/1', 'current_price' => '6.15', 'pack_quantity' => '840.00', 'pack_unit' => 'g']);
    $product->refresh()->recomputeCheapestShop();

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('shops.rows.0.unitPrice.text', '€7.32 /kg')
        ->where('shops.rows.0.isBestValue', true)
        ->where('shops.rows.1.isBestValue', false));
});

it('marks no best-value shop when there is only one shop', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    Shop::factory()->for($product)->create(['url' => 'https://jumbo.com/p/1', 'current_price' => '6.15', 'pack_quantity' => '840.00', 'pack_unit' => 'g']);
    $product->refresh()->recomputeCheapestShop();

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('shops.rows.0.isBestValue', false));
});

it('labels the last alert on the price chart without a hover', function (bool $alerted): void {
    $user = User::factory()->create();
    $product = ownedProduct($user, cheapestPrice: '85.00');
    ProductCheapestHistory::factory()->for($product)->create([
        'cheapest_shop_id' => null,
        'cheapest_price' => '85.00',
        'started_at' => now()->subDays(10),
        'ended_at' => null,
    ]);

    if ($alerted) {
        PriceDropEvent::factory()->for($product)->create([
            'user_id' => $user->id,
            'fired_at' => now()->subDays(2),
            'new_price' => '85.00',
        ]);
    }

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('history.hasNotified', $alerted)
        ->where('history.lines.price.notified', $alerted ? '€85.00' : null));
})->with([
    'after an alert' => [true],
    'before any alert' => [false],
]);

it('says whether each shop has the product in stock', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1', 'current_price' => '4.99', 'current_in_stock' => false]);

    $this->actingAs($user);
    expect(shopRowOn(openProductPage($product), 'ah.nl'))
        ->toHaveKey('stock', 'out')
        ->toHaveKey('stockText', 'Out of stock');
});

it('explains the unit price, the pack price and the read time on hover', function (): void {
    $user = User::factory()->create(['timezone' => 'Europe/Amsterdam']);
    $product = ownedProduct($user);
    Shop::factory()->for($product)->create([
        'url' => 'https://ah.nl/p/1',
        'current_price' => '4.99',
        'pack_quantity' => '660.00',
        'pack_unit' => 'g',
        'last_success_at' => CarbonImmutable::parse('2026-09-23 10:15', 'UTC'),
    ]);
    $product->refresh()->recomputeCheapestShop();

    $this->actingAs($user);
    $page = openProductPage($product);

    expect($page->inertiaProps('shops.unitPriceHint'))->toBe('Price per kilo: the pack price divided by the pack size, so packs of different sizes compare fairly.')
        ->and(shopRowOn($page, 'ah.nl'))
        ->toHaveKey('pack.hint', 'Pack price: what Albert Heijn charges for 660 g.')
        ->toHaveKey('freshness.hint', 'Price last read 23 Sep 2026, 12:15.');
});

it('shows the target as the only alert rule, with no drop beside it', function (): void {
    $user = User::factory()->create();
    $product = smallPackCheapest($user, '6.60');
    // A drop threshold stored on the product no longer alerts, so it is not listed either.
    $product->forceFill(['drop_threshold_pct' => '10.00', 'drop_threshold_abs' => null, 'unit_price_target' => '0.2000', 'unit_price_target_unit' => 'piece'])->save();

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('alerts.rule', '€0.2000 /piece')
        ->where('alerts.note', 'when a price reaches it')
        ->where('alerts.others', []));
});

it('says what a unit-price target comes to for the pack every shop sells', function (string $quantity, string $unit, string $target, string $expected): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);

    foreach (['https://amazon.nl/dp/B0BK923TZY', 'https://zooplus.nl/shop/filters'] as $url) {
        Shop::factory()->for($product)->create(['url' => $url, 'currency' => 'EUR', 'current_price' => '20.00', 'pack_quantity' => $quantity, 'pack_unit' => $unit]);
    }

    $product->forceFill(['target_price' => null, 'unit_price_target' => $target, 'drop_threshold_pct' => null, 'drop_threshold_abs' => null])->save();

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('alerts.note', $expected));
})->with([
    'pieces' => ['5.00', 'piece', '2.5400', 'when a price reaches it (€12.70 for 5 pieces)'],
    'grams' => ['400.00', 'g', '10.0000', 'when a price reaches it (€4.00 for 400 g)'],
]);

it('shows a pack target as a price for the pack of the shop it is pinned to', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    $amazon = Shop::factory()->for($product)->create(['url' => 'https://amazon.nl/dp/B0BK923TZY', 'currency' => 'EUR', 'current_price' => '15.90']);
    $product->forceFill(['unit_price_target' => '14.00', 'unit_price_target_unit' => 'pack', 'unit_price_target_shop_id' => $amazon->id])->save();

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('alerts.rule', '€14.00 /pack')
        ->where('alerts.note', 'when a price reaches it (the pack at Amazon.nl)')
        ->where('alerts.others', []));
});

it('gives no pack price for a unit-price target when the shops sell different packs', function (): void {
    $user = User::factory()->create();
    $product = smallPackCheapest($user, '6.60');
    $product->forceFill(['target_price' => null, 'unit_price_target' => '0.2000', 'drop_threshold_pct' => null, 'drop_threshold_abs' => null])->save();

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('alerts.note', 'when a price reaches it'));
});

it('says any drop when the product has no alert rule and no price yet', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user);
    $product->forceFill(['target_price' => null, 'drop_threshold_pct' => null, 'drop_threshold_abs' => null, 'unit_price_target' => null])->save();

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('alerts.rule', 'Any drop')
        ->where('alerts.note', null));
});

it('lists no rule for a stored price for any pack', function (): void {
    $user = User::factory()->create();
    $product = smallPackCheapest($user, '6.60');
    $product->forceFill(['target_price' => '2.00', 'unit_price_target' => '0.2000', 'unit_price_target_unit' => 'piece', 'drop_threshold_pct' => null, 'drop_threshold_abs' => null])->save();

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('alerts.rule', '€0.2000 /piece')
        ->where('alerts.others', []));
});

it('names the default drop thresholds when the product has none of its own', function (): void {
    $user = User::factory()->create();
    // A €20 reference sits in the <25 tier: 15% or €3.00.
    $product = ownedProduct($user, cheapestPrice: '20.00');
    $product->forceFill(['target_price' => null, 'unit_price_target' => null, 'drop_threshold_pct' => null, 'drop_threshold_abs' => null])->save();
    ProductCheapestHistory::query()->create(['product_id' => $product->id, 'cheapest_price' => '20.00', 'started_at' => now()->subDays(10)]);

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('alerts.rule', '15% drop (default)')
        ->where('alerts.note', null)
        ->where('alerts.others', [['text' => 'or €3.00 drop (default)', 'pack' => null]]));
});

it('names the same default drop the drop check uses on a per-unit reference', function (): void {
    $user = User::factory()->create();
    // €7 for 250 g: €28 a kilo. The pack price and the kilo price sit in
    // different tiers, which is where a guess from the pack price goes wrong.
    $product = ownedProduct($user, cheapestPrice: '7.00');
    $shop = Shop::factory()->for($product)->create(['currency' => 'EUR', 'current_price' => '7.00', 'pack_quantity' => '250.00', 'pack_unit' => 'g']);
    $product->forceFill(['cheapest_shop_id' => $shop->id, 'target_price' => null, 'unit_price_target' => null, 'drop_threshold_pct' => null, 'drop_threshold_abs' => null])->save();
    ProductCheapestHistory::query()->create([
        'product_id' => $product->id, 'cheapest_shop_id' => $shop->id, 'cheapest_price' => '7.00',
        'pack_quantity' => '250.00', 'pack_unit' => 'g', 'started_at' => now()->subDays(10),
    ]);
    $product->refresh();

    $reference = app(Reference::class)->compute($product);

    if ($reference === null) {
        throw new RuntimeException('The product needs a reference for the drop check to compare with.');
    }

    $outcome = app(DropEvaluator::class)->evaluate($product, '6.00', $reference);

    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('alerts.rule', Numeric::trimmed((string) $outcome->thresholdPct) . '% drop (default)'));
});

it('shows no unit figure from a shop\'s own size when the product compares none', function (): void {
    // The sized shop is paused, so it does not vote, and nothing resolves a unit.
    $user = User::factory()->create();
    $product = ownedProduct($user);
    Shop::factory()->for($product)->create(['url' => 'https://bol.com/p/1', 'current_price' => '11.95', 'pack_quantity' => null, 'pack_unit' => null]);
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1', 'current_price' => '12.49', 'pack_quantity' => '500.00', 'pack_unit' => 'g', 'active' => false]);
    $product->refresh()->recomputeCheapestShop();

    $this->actingAs($user);
    $page = openProductPage($product);

    expect(shopRowOn($page, 'ah.nl'))->toHaveKey('price.text', '€12.49')
        ->and(propsText($page))->not->toContain('/kg')
        ->and(ProductMarkdown::of($product->refresh()))->not->toContain('/kg');
});

/**
 * Shops selling 12 pieces, or stating no size when the quantity is null, so
 * their size is estimated from the others.
 *
 * @param  array<string, array{0: string, 1: string|null}>  $rows  host => [price, quantity]
 */
function piecePacks(Product $product, array $rows): void
{
    foreach ($rows as $host => [$price, $quantity]) {
        Shop::factory()->for($product)->create(['url' => "https://{$host}/p/1"])
            ->forceFill([
                'currency' => 'EUR',
                'current_price' => $price,
                'current_in_stock' => true,
                'pack_quantity' => $quantity,
                'pack_unit' => $quantity === null ? null : 'piece',
            ])->save();
    }
}

it('lists a shop with an estimated size by its price per unit, under the best value but above dearer shops', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user, 'Protein bars');
    piecePacks($product, ['dearest.nl' => ['34.90', '12.00'], 'dearer.nl' => ['31.90', '12.00'], 'estimate.nl' => ['23.99', null], 'cheapest.nl' => ['2.23', '12.00']]);

    $this->actingAs($user);
    $hosts = ['cheapest.nl', 'estimate.nl', 'dearer.nl', 'dearest.nl'];
    $page = openProductPage($product);

    expect($page->inertiaProps('shops.rows'))->toHaveCount(4)
        ->and(data_get($page->inertiaProps('shops.rows'), '*.shop.host'))->toBe($hosts)
        ->and(shopRowOn($page, 'estimate.nl'))->toHaveKey('unitPrice.badge.label', 'estimated');

    // The Markdown copy lists the shops in the same order.
    $markdown = (string) $this->get(route('app.products.markdown', $product))->getContent();
    $positions = array_map(fn (string $host): int|false => strpos($markdown, "| [{$host}]"), $hosts);

    expect($positions)->not->toContain(false)
        ->and($positions)->toBe(array_values(Arr::sort($positions)));
});

it('keeps the best value first when a shop with an estimated size is cheaper per unit', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user, 'Protein bars');
    piecePacks($product, ['stated.nl' => ['31.90', '12.00'], 'dearer.nl' => ['34.90', '12.00'], 'estimate.nl' => ['21.60', null]]);

    $this->actingAs($user);
    $rows = openProductPage($product)->inertiaProps('shops.rows');

    expect(data_get($rows, '*.shop.host'))->toBe(['stated.nl', 'estimate.nl', 'dearer.nl'])
        ->and(data_get($rows, '*.isBestValue'))->toBe([true, false, false])
        ->and(data_get($rows, '1.unitPrice.badge.label'))->toBe('estimated');
});

it('gives the estimated badge a hint of its own, apart from the price per unit beside it', function (): void {
    $user = User::factory()->create();
    $product = ownedProduct($user, 'Protein bars');
    piecePacks($product, ['stated.nl' => ['31.90', '12.00'], 'estimate.nl' => ['23.99', null]]);

    $this->actingAs($user);
    expect(shopRowOn(openProductPage($product), 'estimate.nl'))
        ->toHaveKey('unitPrice.text', '€2.00 /piece')
        ->toHaveKey('unitPrice.badge.label', 'estimated')
        ->toHaveKey('unitPrice.badge.hint', 'No pack size on this page. Taken from the other shops on this product, which all agree.');
});

it('offers the suggested category of an uncategorised product, and sets it in one click', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['category' => null, 'suggested_category' => ProductCategory::Cleaning]);
    $this->actingAs($user);
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('product.suggestedCategory', ProductCategory::Cleaning->label()));

    $this->post(route('app.products.category-suggestion.accept', $product))->assertRedirect();

    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('product.suggestedCategory', null)
        ->where('product.category.label', ProductCategory::Cleaning->label()));

    expect($product->refresh()->category)->toBe(ProductCategory::Cleaning)
        ->and($product->category_set_by)->toBe(CategorySource::User)
        ->and($product->suggested_category)->toBeNull();
});

it('drops the suggested category for good when the person declines it', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['category' => null, 'suggested_category' => ProductCategory::Cleaning]);
    $this->actingAs($user);
    $this->post(route('app.products.category-suggestion.decline', $product))->assertRedirect();

    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('product.suggestedCategory', null)
        ->where('product.category', null));

    expect($product->refresh()->category)->toBeNull()
        ->and($product->suggested_category)->toBeNull()
        ->and($product->category_set_by)->toBe(CategorySource::User);
});

it('answers 404 to every action on a product or a shop of someone else', function (string $method, string $route, array $data): void {
    $theirs = Shop::factory()->create(['notes' => 'Theirs']);
    $product = $theirs->product()->sole();
    $mine = User::factory()->create();
    $this->actingAs($mine);

    $this->call($method, route($route, str_contains($route, '.shops.') ? [$product, $theirs] : $product), $data)->assertNotFound();

    expect($product->refresh()->active)->toBeTrue()
        ->and($product->share_slug)->toBeNull()
        ->and($theirs->refresh()->notes)->toBe('Theirs');
})->with([
    'pause' => ['PATCH', 'app.products.tracking', ['active' => false]],
    'share' => ['POST', 'app.products.share-link.store', []],
    'hide the article-number warning' => ['DELETE', 'app.products.gtin-warning.destroy', []],
    'change the link' => ['PATCH', 'app.products.shops.url', ['url' => 'https://shop.example.com/p/2']],
    'change the pack size' => ['PATCH', 'app.products.shops.pack-size', ['amount' => '1', 'unit' => 'kg']],
    'change the notes' => ['PATCH', 'app.products.shops.notes', ['notes' => 'Mine']],
]);

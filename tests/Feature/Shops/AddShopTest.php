<?php declare(strict_types=1);

use App\Actions\Shops\ProbeOutcome;
use App\Actions\Shops\ShopDraft;
use App\Http\Web\ProbePresenter;
use App\Models\PriceCheck;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\PriceAdapters\ShopSnapshot;
use App\Support\Iso4217;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    Cache::flush();
    RateLimiter::clear('dipcatch:fetcher:host:shop.example.com');
});

/** A product in euros, with its owner signed in. */
function addShopProduct(string $title = 'Demo product'): Product
{
    $product = Product::factory()->create(['currency' => 'EUR', 'title' => $title]);
    test()->actingAs($product->user()->sole());

    return $product;
}

/**
 * A page that is not JSON-LD, or one with a bare Product.
 *
 * @param  array<string, mixed>|string  $page
 */
function fakeAddShopPage(array|string $page): void
{
    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/p/1' => Http::response(is_string($page) ? $page : withJsonLd(json_encode($page, JSON_THROW_ON_ERROR)), 200, ['Content-Type' => 'text/html']),
    ]);
}

/**
 * @param  array<string, mixed>  $fields
 * @return array<string, mixed>
 */
function jsonLdItem(array $fields = []): array
{
    return ['@type' => 'Product', 'name' => 'Demo Item', ...$fields, 'offers' => ['@type' => 'Offer', 'price' => '50.00', 'priceCurrency' => 'EUR', 'availability' => 'https://schema.org/InStock']];
}

/**
 * @param  list<array{0: string, 1: string, 2: string}>  $variants  Name, id and price.
 * @return array<string, mixed>
 */
function jsonLdVariants(array $variants): array
{
    return [
        '@context' => 'https://schema.org',
        '@type' => 'ProductGroup',
        'name' => 'Family',
        'hasVariant' => array_map(static fn (array $variant): array => [
            '@type' => 'Product',
            'name' => $variant[0],
            'productID' => $variant[1],
            'url' => "https://shop.example.com/p/{$variant[1]}/",
            'offers' => ['@type' => 'Offer', 'price' => $variant[2], 'priceCurrency' => 'EUR'],
        ], $variants),
    ];
}

test('a check shows what the page says, and saves nothing', function (): void {
    Http::fake(fakeJsonLdOffer());
    $product = addShopProduct();

    probeShop('https://shop.example.com/p/1', $product)
        ->assertOk()
        ->assertJsonPath('state', 'preview')
        ->assertJsonPath('preview.price', '€50.00')
        ->assertJsonPath('preview.shop.host', 'shop.example.com')
        ->assertJsonPath('preview.stock', 'in');

    expect(Shop::query()->count())->toBe(0);
});

test('confirm persists offer + initial price_check + recomputes cheapest', function (): void {
    Http::fake(fakeJsonLdOffer());
    $product = addShopProduct();

    addProbedShop($product, probeShop('https://shop.example.com/p/1', $product))->assertRedirect()->assertSessionHasNoErrors();

    $shop = Shop::query()->where('product_id', $product->id)->sole();
    expect($shop->url)->toBe('https://shop.example.com/p/1')
        ->and($shop->host)->toBe('shop.example.com')
        ->and((string) $shop->current_price)->toBe('50.00')
        ->and(PriceCheck::query()->where('shop_id', $shop->id)->count())->toBe(1);

    $product->refresh();
    expect($product->cheapest_shop_id)->toBe($shop->id)
        ->and((string) $product->cheapest_price)->toBe('50.00');
});

test('duplicate URL surfaces duplicate error without fetch', function (): void {
    Http::fake();
    $product = addShopProduct();
    Shop::factory()->for($product)->create(['url' => 'https://shop.example.com/p/1']);

    probeShop('https://shop.example.com/p/1?utm_source=x', $product)
        ->assertJsonPath('state', 'error')
        ->assertJsonPath('error.code', 'duplicate')
        ->assertJsonPath('error.message', 'This URL is already tracked for this product (shop.example.com).')
        ->assertJsonPath('error.linkToken', null);

    Http::assertNothingSent();
});

test('robots-blocked URL is rejected without persisting', function (): void {
    config()->set('site.contact_email', 'hello@example.test');

    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response("User-agent: *\nDisallow: /", 200),
        'https://shop.example.com/p/1' => Http::response('<html>ok</html>', 200),
    ]);

    probeShop('https://shop.example.com/p/1', addShopProduct())
        ->assertJsonPath('state', 'error')
        ->assertJsonPath('error.code', 'robots_disallowed')
        ->assertJsonPath('error.offersRequest', false);

    expect(Shop::query()->count())->toBe(0);
});

test('an unservable shop explains itself instead of printing the raw error code', function (): void {
    Http::fake(); // The check is host-based, before any fetch.

    $probe = probeShop('https://www.plus.nl/product/fanta-orange-fles-1500-ml-991700', addShopProduct())
        ->assertJsonPath('state', 'error')
        ->assertJsonPath('error.code', 'shop_not_servable');

    expect($probe->json('error.message'))->toContain('builds its prices in the browser')->not->toContain('shop_not_servable');
    Http::assertNothingSent();
});

test('currency mismatch is surfaced inline', function (): void {
    Http::fake(fakeJsonLdOffer('https://shop.example.com/p/1', '50.00', 'GBP'));

    $probe = probeShop('https://shop.example.com/p/1', addShopProduct())
        ->assertJsonPath('state', 'error')
        ->assertJsonPath('error.code', 'currency_mismatch');

    expect($probe->json('error.message'))->toStartWith('That shop sells in GBP but this product is tracked in EUR.');
});

test('a page without a readable price asks for manual selectors, and saves nothing', function (): void {
    fakeAddShopPage('<html><body>no metadata</body></html>');

    probeShop('https://shop.example.com/p/1', addShopProduct())
        ->assertExactJson(['state' => 'manual_selector', 'message' => null]);

    expect(Shop::query()->count())->toBe(0);
});

test('an extraction that selectors cannot help stays an error, and offers to request the shop', function (): void {
    // jsonld_no_offer is an extraction reason but not one the selectors form is for.
    fakeAddShopPage(['@context' => 'https://schema.org', '@type' => 'Product', 'name' => 'No-Offer Product']);

    $probe = probeShop('https://shop.example.com/p/1', addShopProduct())
        ->assertJsonPath('state', 'error')
        ->assertJsonPath('error.code', 'extraction_failed')
        ->assertJsonPath('error.offersRequest', true);

    expect($probe->json('error.message'))->toStartWith('DipCatch could not read a price from that page')
        ->and(Shop::query()->count())->toBe(0);
});

test('manual selector flow extracts price and persists offer with selectors', function (): void {
    fakeAddShopPage('<html><body><h1>Manual Item</h1><p class="name">Named by hand</p><span class="cost">€ 19,95</span></body></html>');
    $product = addShopProduct();

    probeShop('https://shop.example.com/p/1', $product)->assertJsonPath('state', 'manual_selector');
    $probe = probeShop('https://shop.example.com/p/1', $product, ['selectors' => ['price' => '.cost', 'title' => '.name', 'image' => ''], 'currency' => 'EUR'])
        ->assertJsonPath('state', 'preview')
        ->assertJsonPath('preview.price', '€19.95')
        ->assertJsonPath('preview.title', 'Named by hand')
        ->assertJsonPath('preview.source', 'Extracted via manual selector.');
    addProbedShop($product, $probe)->assertSessionHasNoErrors();

    $shop = $product->shops()->sole();
    expect($shop->adapter_key)->toBe('user-selector')
        ->and($shop->price_selector)->toBe('.cost')
        ->and($shop->title_selector)->toBe('.name')
        ->and($shop->image_selector)->toBeNull()
        ->and((string) $shop->current_price)->toBe('19.95');
});

test('manual selector that matches nothing surfaces inline error', function (): void {
    fakeAddShopPage('<html><body><div class="x">x</div></body></html>');

    probeShop('https://shop.example.com/p/1', addShopProduct(), ['selectors' => ['price' => '.does-not-exist'], 'currency' => 'EUR'])
        ->assertExactJson(['state' => 'manual_selector', 'message' => 'No element on the page matches that selector.']);

    expect(Shop::query()->count())->toBe(0);
});

test('selectors without a price selector, and an unknown currency, are refused before any fetch', function (): void {
    Http::fake();
    $product = addShopProduct();

    probeShop('https://shop.example.com/p/1', $product, ['selectors' => ['price' => ' ', 'title' => 'h1']])
        ->assertJsonValidationErrors(['selectors.price' => 'Price selector is required.']);
    probeShop('https://shop.example.com/p/1', $product, ['selectors' => ['price' => '.cost'], 'currency' => 'XXX'])
        ->assertJsonValidationErrorFor('currency');

    Http::assertNothingSent();
});

test('the currencies in the selectors form are the ones the server takes', function (): void {
    preg_match_all("/'([A-Z]{3})'/", File::get(resource_path('js/lib/currencies.ts')), $codes);

    expect($codes[1])->toBe(Iso4217::CODES);
});

test('an empty URL is refused and does not fetch', function (): void {
    Http::fake();

    probeShop('   ', addShopProduct())->assertJsonValidationErrors(['url' => 'Paste a product link above.']);

    Http::assertNothingSent();
});

test('ambiguous variants surfaces chooser and selecting a variant proceeds to preview', function (): void {
    fakeAddShopPage(jsonLdVariants([['Feliway 1-pack', '111-1', '23.95'], ['Feliway 3-pack', '111-3', '52.86']]));
    $product = addShopProduct();

    $chooser = probeShop('https://shop.example.com/p/1', $product)
        ->assertJsonPath('state', 'variant_chooser')
        ->assertJsonPath('chosen', '111-1');

    expect($chooser->json('variants'))->toHaveCount(2)
        ->and($chooser->json('variants.0.label'))->toBe('Feliway 1-pack')
        ->and($chooser->json('variants.1.description'))->toContain('€52.86');

    $probe = probeShop('https://shop.example.com/p/1', $product, ['variant_key' => '111-3'])
        ->assertJsonPath('state', 'preview')
        ->assertJsonPath('preview.price', '€52.86');
    addProbedShop($product, $probe)->assertSessionHasNoErrors();

    $shop = $product->shops()->sole();
    expect($shop->variant_key)->toBe('111-3')
        ->and((string) $shop->current_price)->toBe('52.86');
});

test('confirm stores the pack size parsed from a non-authoritative title', function (): void {
    Http::fake(fakeJsonLdOffer('https://shop.example.com/p/1', '1.79', name: 'HiPRO Protein Drink Mango 300ml'));
    $product = addShopProduct();

    addProbedShop($product, probeShop('https://shop.example.com/p/1', $product));

    $shop = $product->shops()->sole();
    expect((string) $shop->pack_quantity)->toBe('300.00')
        ->and($shop->pack_unit)->toBe('ml');
});

test('confirm stores no pack size when the title names none', function (): void {
    Http::fake(fakeJsonLdOffer());
    $product = addShopProduct();

    addProbedShop($product, probeShop('https://shop.example.com/p/1', $product));

    $shop = $product->shops()->sole();
    expect($shop->pack_quantity)->toBeNull()
        ->and($shop->pack_unit)->toBeNull()
        ->and($shop->unitPrice())->toBeNull()
        ->and($shop->unitPriceLabel())->toBeNull();
});

test('a product the caller does not own cannot be checked for', function (array $input): void {
    Http::fake();
    $product = addShopProduct();
    $this->actingAs(User::factory()->create());

    $this->postJson(route('app.shop-probe'), ['url' => 'https://shop.example.com/p/1', 'product_id' => $product->id, ...$input])->assertNotFound();

    Http::assertNothingSent();
})->with([
    'a link' => [[]],
    'selectors' => [['selectors' => ['price' => '.cost'], 'currency' => 'EUR']],
    'a variant' => [['variant_key' => 'v1']],
]);

test('a guest cannot check a page', function (): void {
    Http::fake();

    probeShop('https://shop.example.com/p/1')->assertUnauthorized();

    Http::assertNothingSent();
});

test('an address inside the network is never fetched', function (string $url): void {
    config()->set('dipcatch.fetcher.allow_private_ips', false);
    Http::fake();

    probeShop($url, addShopProduct())->assertOk()->assertJsonPath('state', 'error');

    Http::assertNothingSent();
})->with([
    'cloud metadata' => 'http://169.254.169.254/latest/meta-data/',
    'loopback' => 'http://127.0.0.1/admin',
    'private network' => 'http://10.0.0.5/',
    'no web address' => 'file:///etc/passwd',
]);

test('a preview adds a shop once, for the account and to the product it was made for', function (): void {
    Http::fake(fakeJsonLdOffer());
    $product = addShopProduct();
    $owner = $product->user()->sole();
    $second = Product::factory()->for($owner)->create(['currency' => 'EUR']);
    $probe = probeShop('https://shop.example.com/p/1', $product);

    addProbedShop($second, $probe)->assertSessionHasErrors('draft');

    $this->actingAs(User::factory()->create());
    addProbedShop($product, $probe)->assertNotFound();

    $this->actingAs($owner);
    $probe = probeShop('https://shop.example.com/p/1', $product);
    addProbedShop($product, $probe)->assertSessionHasNoErrors();
    addProbedShop($product, $probe)->assertSessionHasErrors('draft');
    $this->post(route('app.products.shops.store', $product), ['draft' => 'made up'])->assertSessionHasErrors('draft');

    expect($product->shops()->count())->toBe(1)->and($second->shops()->count())->toBe(0);
});

test('a preview that is too old asks for another check', function (): void {
    Http::fake(fakeJsonLdOffer());
    $product = addShopProduct();
    $probe = probeShop('https://shop.example.com/p/1', $product);

    $this->travel(16)->minutes();

    addProbedShop($product, $probe)->assertSessionHasErrors(['draft' => 'This page needs another check before it can be added.']);
    expect(Shop::query()->count())->toBe(0);
});

/**
 * @param  array<string, mixed>  $terms
 * @return array<string, mixed>
 */
function bundlePreview(array $terms = []): array
{
    // `2 for 2.99` divides to 1.495, which rounds to 1.50.
    $outcome = ProbeOutcome::success(new ShopSnapshot('Fizzy water', imageUrl: null, price: '1.50', currency: 'EUR', inStock: true), 'https://shop.example.com/p/1', 'shop.example.com', 'jsonld');

    return ProbePresenter::page($outcome, ShopDraft::fromSnapshot([
        'title' => 'Fizzy water',
        'price' => '1.50',
        'single_item_price' => '1.79',
        'bundle_quantity' => 2,
        'bundle_total_price' => '2.99',
        'currency' => 'EUR',
        'in_stock' => true,
        ...$terms,
    ], 'https://shop.example.com/p/1', 'jsonld'));
}

test('the preview gives the regular price when the bundle total does not divide cleanly', function (): void {
    expect(bundlePreview())->toMatchArray(['price' => '€1.50', 'regularPrice' => '€1.79']);
});

test('the preview offers no bundle the draft would drop', function (): void {
    // A promotion date that does not parse drops the bundle from what is
    // written, so the preview must not promise it either.
    expect(bundlePreview(['promotion_ends_at' => 'not-a-date']))->toMatchArray(['bundleLabel' => null, 'regularPrice' => null]);
});

test('the preview states a running bundle in the shop\'s words, with its deadline', function (): void {
    $preview = bundlePreview([
        'promotion_starts_at' => now()->subDay()->toIso8601String(),
        'promotion_ends_at' => now()->addDays(3)->toIso8601String(),
        'promotion_label' => '2 VOOR 2.99',
    ]);

    expect($preview['bundleLabel'])->toStartWith('2 VOOR 2.99 until')->and($preview['regularPrice'])->toBe('€1.79');
});

test('the add-shop preview leads with the price per unit when the page states a pack size', function (): void {
    Http::fake(fakeJsonLdOffer(price: '1.99', name: 'Chips naturel 370 g'));

    probeShop('https://shop.example.com/p/1', addShopProduct())
        ->assertJsonPath('preview.unitPrice', '€5.38 /kg')
        ->assertJsonPath('preview.packLine', '€1.99 for 370 g');
});

test('the variant chooser states a price per unit for a variant whose name gives its size', function (): void {
    fakeAddShopPage(jsonLdVariants([['Cola 330 ml', 'can', '0.99'], ['Cola 1.5 l', 'bottle', '2.29']]));

    probeShop('https://shop.example.com/p/1', addShopProduct())
        ->assertJsonPath('state', 'variant_chooser')
        ->assertJsonPath('variants.0.description', '€3.00 /l · €0.99 for 330 ml · can')
        ->assertJsonPath('variants.1.description', '€1.53 /l · €2.29 for 1.5 L · bottle');
});

/**
 * A page like brekz.nl: one Product named without a size, each variant an
 * offer naming its own, and no variant in the URL.
 */
function fakePackVariantsPage(): void
{
    $offer = static fn (string $size, string $price, string $sku): array => [
        '@type' => 'Offer',
        'name' => 'Iams Adult met verse kip - ' . $size,
        'price' => $price,
        'priceCurrency' => 'EUR',
        'sku' => $sku,
        'availability' => 'https://schema.org/InStock',
    ];

    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/iams-kip.html' => Http::response(withJsonLd(json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => 'Iams Adult met verse kip',
            'offers' => [$offer('3 kg', '15.89', 'kip-3'), $offer('10 kg', '24.97', 'kip-10'), $offer('2 x 10 kg', '48.94', 'kip-20')],
        ], JSON_THROW_ON_ERROR)), 200, ['Content-Type' => 'text/html']),
    ]);
}

test('a variant matching the pack the product already tracks is picked without asking', function (): void {
    fakePackVariantsPage();
    $product = addShopProduct('IAMS Adult met Kip');
    Shop::factory()->for($product)->create(['pack_quantity' => 10000, 'pack_unit' => 'g']);

    $probe = probeShop('https://shop.example.com/iams-kip.html', $product)
        ->assertJsonPath('state', 'preview')
        ->assertJsonPath('preview.price', '€24.97')
        ->assertJsonPath('preview.variantPicked', true);
    addProbedShop($product, $probe);

    expect($product->shops()->where('variant_key', 'kip-10')->sole()->current_price)->toBe('24.97');
});

test('a picked variant can be swapped for another from the preview', function (): void {
    fakePackVariantsPage();
    $product = addShopProduct('IAMS Adult met Kip 10 kg');

    // No shop states a size yet, so the product's own title answers. The
    // preview brings the other variants along for "Choose another".
    $picked = probeShop('https://shop.example.com/iams-kip.html', $product)->assertJsonPath('preview.variantKey', 'kip-10');
    expect(array_column((array) $picked->json('variants'), 'key'))->toBe(['kip-3', 'kip-10', 'kip-20']);

    $probe = probeShop('https://shop.example.com/iams-kip.html', $product, ['variant_key' => 'kip-3'])
        ->assertJsonPath('state', 'preview')
        ->assertJsonPath('preview.price', '€15.89')
        ->assertJsonPath('preview.variantPicked', false);
    addProbedShop($product, $probe);

    expect($product->shops()->sole()->variant_key)->toBe('kip-3');
});

test('a product whose shops sell different packs is asked, not guessed for', function (): void {
    fakePackVariantsPage();
    $product = addShopProduct();
    Shop::factory()->for($product)->create(['pack_quantity' => 10000, 'pack_unit' => 'g']);
    Shop::factory()->for($product)->create(['pack_quantity' => 3000, 'pack_unit' => 'g']);

    probeShop('https://shop.example.com/iams-kip.html', $product)->assertJsonPath('state', 'variant_chooser');
});

test('the preview notes a pack size none of the tracked shops sells', function (string $name, ?string $tracked, bool $noted): void {
    Http::fake(fakeJsonLdOffer(name: $name));
    $product = addShopProduct();

    if ($tracked !== null) {
        [$quantity, $unit] = explode(' ', $tracked);
        Shop::factory()->for($product)->create(['url' => 'https://other.example.com/p/1', 'pack_quantity' => $quantity, 'pack_unit' => $unit]);
    }

    probeShop('https://shop.example.com/p/1', $product)
        ->assertJsonPath('state', 'preview')
        ->assertJsonPath('preview.comparison.otherPack', $noted ? 'This page sells 300 g. Your other shops sell 100 g. DipCatch compares them per kilo.' : null);
})->with([
    'another size, same unit' => ['Milka Mmmax 300 g', '100 g', true],
    'the same size' => ['Milka Choco Biscuit 100 g', '100 g', false],
    'another unit' => ['Milka Choco Biscuit 300 g', '12 piece', false],
    'no tracked size' => ['Milka Mmmax 300 g', null, false],
    'no size on the page' => ['Milka Mmmax', '100 g', false],
]);

test('the preview puts the page beside the product, with a photo and a link to the page', function (): void {
    Http::fake(fakeJsonLdOffer());
    $product = addShopProduct('Tracked coffee beans');
    Shop::factory()->for($product)->create(['url' => 'https://other.example.com/p/1', 'pack_quantity' => 500, 'pack_unit' => 'g']);

    $probe = probeShop('https://shop.example.com/p/1', $product);

    expect($probe->json('preview.page'))->toMatchArray(['href' => 'https://shop.example.com/p/1', 'rel' => 'noopener noreferrer', 'name' => 'shop.example.com'])
        ->and($probe->json('preview.images'))->toBe(['https://shop.example.com/img.jpg'])
        ->and($probe->collect('preview.comparison.productTitle')->pluck('text')->implode(' '))->toBe('Tracked coffee beans')
        ->and($probe->json('preview.comparison.productShops'))->toBe(['other.example.com · 500 g']);
});

test('the preview says when the page has the barcode of a tracked shop', function (?string $pageGtin, ?string $shopGtin, bool $shown): void {
    fakeAddShopPage(jsonLdItem($pageGtin === null ? [] : ['gtin13' => $pageGtin]));
    $product = addShopProduct();
    Shop::factory()->for($product)->create(['url' => 'https://other.example.com/p/1', 'gtin' => $shopGtin]);

    probeShop('https://shop.example.com/p/1', $product)
        ->assertJsonPath('state', 'preview')
        ->assertJsonPath('preview.comparison.barcodeShop', $shown ? 'other.example.com' : null);
})->with([
    'the same barcode' => ['4006381333931', '4006381333931', true],
    'another barcode' => ['5901234123457', '4006381333931', false],
    'no barcode on either side' => [null, null, false],
]);

test('the preview never links to a page that is not http(s)', function (): void {
    $outcome = ProbeOutcome::success(new ShopSnapshot('Item', imageUrl: null, price: '1.00', currency: 'EUR', inStock: true), 'javascript:alert(1)', 'shop.example.com', 'jsonld');
    $draft = ShopDraft::fromSnapshot(['title' => 'Item', 'price' => '1.00', 'currency' => 'EUR'], 'javascript:alert(1)', 'jsonld');

    expect(ProbePresenter::page($outcome, $draft)['page'])->toBeNull();
});

test('the preview says when the page sells the pack a tracked shop sells', function (): void {
    Http::fake(fakeJsonLdOffer(name: 'Milka Choco Biscuit 100 g'));
    $product = addShopProduct();
    Shop::factory()->for($product)->create(['url' => 'https://other.example.com/p/1', 'pack_quantity' => 100, 'pack_unit' => 'g']);

    probeShop('https://shop.example.com/p/1', $product)
        ->assertJsonPath('preview.comparison.samePack', true)
        ->assertJsonPath('preview.comparison.otherPack', null);
});

test('the preview marks the words the page title and the product title do not share', function (): void {
    Http::fake(fakeJsonLdOffer(name: 'HiPRO Protein Drink Mango 300ml'));
    $product = addShopProduct('HiPRO Protein Drink Vanille 300 ml');
    Shop::factory()->for($product)->create(['url' => 'https://other.example.com/p/1']);

    $probe = probeShop('https://shop.example.com/p/1', $product);
    $marked = static fn (string $title): array => $probe->collect("preview.comparison.{$title}")->where('differs', true)->pluck('text')->all();

    expect($marked('pageTitle'))->toBe(['Mango'])->and($marked('productTitle'))->toBe(['Vanille']);
});

test('the preview offers every photo the page lists, the main one first', function (): void {
    fakeAddShopPage(jsonLdItem(['image' => ['/img/front.jpg', 'https://cdn.example.com/back.jpg', 'javascript:alert(1)', '/img/front.jpg']]));

    probeShop('https://shop.example.com/p/1', addShopProduct())
        ->assertJsonPath('preview.images', ['https://shop.example.com/img/front.jpg', 'https://cdn.example.com/back.jpg']);
});

test('the preview offers eight photos at most', function (): void {
    fakeAddShopPage(jsonLdItem(['image' => array_map(static fn (int $i): string => "https://cdn.example.com/{$i}.jpg", range(1, 10))]));

    $images = probeShop('https://shop.example.com/p/1', addShopProduct())->json('preview.images');

    expect($images)->toHaveCount(8)->and($images[0])->toBe('https://cdn.example.com/1.jpg');
});

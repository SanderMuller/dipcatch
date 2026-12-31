<?php declare(strict_types=1);

use App\Actions\Shops\ProbeBudget;
use App\Enums\ShopKind;
use App\Models\CheckjebonChain;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopSuggestionDismissal;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Cache::flush();
    seedChains();
});

function suggestionProduct(?User $owner = null): Product
{
    $product = Product::factory()->for($owner ?? User::factory()->create())->create([
        'title' => 'Beemster Extra belegen 48+ plakken',
        'currency' => 'EUR',
    ]);

    Shop::factory()->for($product)->create([
        'url' => 'https://kaasshop.test/p/1',
        'pack_quantity' => '150.00',
        'pack_unit' => 'g',
    ]);

    return $product->refresh();
}

/** @return list<string> */
function suggestedShopNames(Product $product): array
{
    return array_values(array_filter(array_column(array_column(shopSuggestions($product)['catalogue'], 'shop'), 'name'), is_string(...)));
}

test('it lists a trackable and an untrackable suggestion, each labelled', function (): void {
    seedRow('spar', 'Beemster Extra belegen 48+ plakken', '150 g', '3.69', link: 'beemster-spar-1/');
    seedRow('plus', 'Beemster Extra belegen 48+ plakken', '150 g', '3.39', link: 'beemster-plus-1');

    $rows = collect(shopSuggestions(suggestionProduct())['catalogue'])->keyBy('chain');

    // Per kilo first, the dataset's pack price beside it, through the money formatter.
    expect($rows['spar'])->toMatchArray([
        'trackable' => true,
        'unitPrice' => '€24.60 /kg',
        'price' => 'dataset price €3.69 for 150 g',
        'priceHint' => 'Regular price from the daily dataset',
        'url' => 'https://www.spar.nl/beemster-spar-1/',
    ])
        // Both rows link out: a shopper may want to see a product before
        // tracking it, not only when tracking is impossible.
        ->and($rows['spar']['open'])->toMatchArray(['href' => 'https://www.spar.nl/beemster-spar-1/'])
        ->and($rows['plus'])->toMatchArray(['trackable' => false])
        ->and($rows['plus']['open'])->toMatchArray(['href' => 'https://www.plus.nl/product/beemster-plus-1'])
        ->and($rows['plus']['shop'])->toMatchArray(['name' => 'PLUS']);
});

test('dismissing a suggestion persists and removes it from the list', function (): void {
    $row = seedRow('spar', 'Beemster Extra belegen 48+ plakken', '150 g', '3.69', link: 'beemster-spar-1/');

    $product = suggestionProduct();
    $this->actingAs($product->user()->sole());
    expect(suggestedShopNames($product))->toBe(['SPAR']);

    $this->post(route('app.products.suggestions.dismiss', $product), ['chain' => 'spar', 'external_id' => $row->external_id])->assertRedirect();

    expect(suggestedShopNames($product))->toBeEmpty()
        ->and(ShopSuggestionDismissal::query()->count())->toBe(1);
});

test('an untrackable suggestion is kept as a link and leaves the list', function (): void {
    $row = seedRow('plus', 'Beemster Extra belegen 48+ plakken', '150 g', '3.39', link: 'beemster-plus-1');

    $product = suggestionProduct();
    $this->actingAs($product->user()->sole());

    $this->post(route('app.products.suggestions.keep-link', $product), ['chain' => 'plus', 'external_id' => $row->external_id])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.heading', 'Kept as a link');

    $shop = $product->shops()->where('kind', ShopKind::Reference->value)->sole();

    expect($shop->url)->toBe('https://www.plus.nl/product/beemster-plus-1')
        ->and($shop->current_price)->toBeNull()
        ->and(suggestedShopNames($product))->toBeEmpty();
});

test('keeping as a link refuses a trackable suggestion and an unlisted one', function (string $chain, string $externalId): void {
    seedRow('spar', 'Beemster Extra belegen 48+ plakken', '150 g', '3.69', link: 'beemster-spar-1/');

    $product = suggestionProduct();
    $this->actingAs($product->user()->sole());

    $this->post(route('app.products.suggestions.keep-link', $product), ['chain' => $chain, 'external_id' => $externalId])->assertInertiaFlashMissing('toast');

    expect($product->shops()->count())->toBe(1);
})->with([
    'trackable' => ['spar', 'beemster-spar-1/'],
    'not listed' => ['plus', 'made-up-id'],
]);

test('keeping as a link counts against the shop limit', function (): void {
    config()->set('plans.free.max_shops_per_product', 1);
    $row = seedRow('plus', 'Beemster Extra belegen 48+ plakken', '150 g', '3.39', link: 'beemster-plus-1');

    $product = suggestionProduct();
    $this->actingAs($product->user()->sole());

    $this->post(route('app.products.suggestions.keep-link', $product), ['chain' => 'plus', 'external_id' => $row->external_id])
        ->assertSessionHasErrors('limit')
        ->assertInertiaFlash('toast.variant', 'warning');

    expect($product->shops()->count())->toBe(1);
});

test('it can say so when the catalogue holds no match for this product', function (): void {
    seedRow('spar', 'Something else entirely', '1 l', '2.00', link: 'other-1');

    expect(shopSuggestions(suggestionProduct()))->toMatchArray(['catalogue' => [], 'web' => [], 'catalogueUsable' => true]);
});

test('it stays silent when every chain is stale — that is not an answer about this product', function (): void {
    CheckjebonChain::query()->update(['refreshed_at' => now()->subHours(97)]);
    seedRow('spar', 'Beemster Extra belegen 48+ plakken', '150 g', '3.69', refreshedAt: now()->subHours(97), link: 'beemster-spar-1/');

    expect(shopSuggestions(suggestionProduct()))->toMatchArray(['catalogue' => [], 'catalogueUsable' => false]);
});

test('it stays silent when the catalogue itself is empty', function (): void {
    // An import keeps no chain without prices.
    CheckjebonChain::query()->delete();

    expect(shopSuggestions(suggestionProduct()))->toMatchArray(['catalogue' => [], 'catalogueUsable' => false]);
});

test('accepting several suggestions in a row hits the per-user probe budget', function (): void {
    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/*' => Http::response('<html><body>no metadata</body></html>', 200),
    ]);

    $product = suggestionProduct();
    $this->actingAs($product->user()->sole());

    foreach (range(1, ProbeBudget::PER_MINUTE) as $attempt) {
        probeShop("https://shop.example.com/p/{$attempt}", $product);
    }

    // One budget for the account, so a check for a new product is over it too.
    foreach ([$product, null] as $for) {
        probeShop('https://shop.example.com/p/over', $for)
            ->assertJsonPath('state', 'error')
            ->assertJsonPath('error.code', 'probe_rate_limited')
            ->assertJsonPath('error.linkToken', null);
    }
});

test('another user cannot act on the suggestions of a product they do not own', function (string $route, array $input): void {
    seedRow('spar', 'Beemster Extra belegen 48+ plakken', '150 g', '3.69', link: 'beemster-spar-1/');
    seedRow('plus', 'Beemster Extra belegen 48+ plakken', '150 g', '3.39', link: 'beemster-plus-1');

    $product = suggestionProduct();
    $this->actingAs(User::factory()->create());

    $this->post(route($route, $product), $input)->assertNotFound();

    expect(ShopSuggestionDismissal::query()->count())->toBe(0)->and($product->shops()->count())->toBe(1);
})->with([
    'hide' => ['app.products.suggestions.dismiss', ['chain' => 'spar', 'external_id' => 'beemster-spar-1/']],
    'keep as a link' => ['app.products.suggestions.keep-link', ['chain' => 'plus', 'external_id' => 'beemster-plus-1']],
    'add' => ['app.products.shops.store', ['draft' => 'x']],
    'keep a refused page' => ['app.products.shops.keep-link', ['token' => 'x']],
]);

test('labels a bol.com suggestion with bol.com\'s own price, not the dataset\'s', function (): void {
    CheckjebonChain::query()->create(['chain' => 'bol', 'label' => 'bol.com', 'base_url' => 'https://www.bol.com/nl/nl/p/', 'refreshed_at' => now()]);
    seedRow('bol', 'Beemster Extra belegen 48+ plakken', '150 g', '3.59', link: 'beemster/9300000001/');

    expect(shopSuggestions(suggestionProduct())['catalogue'][0]['price'])->toBe('bol.com price €3.59 for 150 g');
});

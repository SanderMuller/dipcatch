<?php declare(strict_types=1);

use App\Enums\WebFindingStatus;
use App\Models\HiddenShop;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Models\WebShopFinding;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    Cache::flush();
    // Showing a SPAR suggestion checks its page after the response.
    Http::fake();
    seedChains();
    seedRow('spar', 'Beemster Extra belegen 48+ plakken', '150 g', '3.69', link: 'beemster-spar');
    seedRow('lidl', 'Beemster Extra belegen 48+ plakken', '150 g', '3.29', link: 'beemster-lidl');
    seedRow('ah', 'Beemster Extra belegen 48+ plakken', '150 g', '3.49', link: 'beemster-ah');
});

function hidingProduct(?User $owner = null, bool $shopChecks = false): Product
{
    $owner ??= User::factory()->create(['shop_checks' => $shopChecks]);

    if ($shopChecks) {
        subscribeUser($owner);
    }

    $product = Product::factory()->for($owner)->create(['title' => 'Beemster Extra belegen 48+ plakken', 'currency' => 'EUR']);
    Shop::factory()->for($product)->create(['url' => 'https://kaasshop.test/p/1', 'pack_quantity' => '150.00', 'pack_unit' => 'g']);

    return $product->refresh();
}

/**
 * The shops "Don’t suggest …" names on a product.
 *
 * @return list<string>
 */
function panelChains(Product $product): array
{
    return array_values(array_filter(array_column(shopSuggestions($product)['catalogue'], 'hideName'), is_string(...)));
}

it('covers the host and its subdomains, not a host that only ends the same way', function (): void {
    expect(HiddenShop::covers(['spar.nl'], 'spar.nl'))->toBeTrue()
        ->and(HiddenShop::covers(['spar.nl'], 'www.spar.nl'))->toBeTrue()
        ->and(HiddenShop::covers(['spar.nl'], 'shop.spar.nl'))->toBeTrue()
        ->and(HiddenShop::covers(['spar.nl'], 'myspar.nl'))->toBeFalse()
        ->and(HiddenShop::covers([], 'spar.nl'))->toBeFalse();
});

it('stops suggesting a shop on every product once it is hidden from one, and offers Undo', function (): void {
    $product = hidingProduct();
    $other = hidingProduct($product->user()->sole());
    $this->actingAs($product->user()->sole());

    $this->post(route('app.hidden-shops.store'), ['host' => 'www.spar.nl'])
        ->assertRedirect()
        ->assertInertiaFlash('toast.text', 'SPAR won’t be suggested again.')
        ->assertInertiaFlash('toast.action.label', 'Undo')
        ->assertInertiaFlash('toast.action.url', route('app.hidden-shops.destroy'));

    expect(HiddenShop::query()->sole()->only(['host', 'label']))->toBe(['host' => 'spar.nl', 'label' => 'SPAR'])
        ->and(panelChains($product))->not->toContain('SPAR')
        ->and(panelChains($other))->not->toContain('SPAR')->toContain('AH');
});

it('hides Lidl under every address it is known by, by its short name', function (string $host): void {
    $product = hidingProduct();
    expect(panelChains($product))->toContain('Lidl');

    HiddenShop::hide($product->user()->sole(), $host);

    expect(panelChains($product))->not->toContain('Lidl')->toContain('SPAR')
        ->and(HiddenShop::query()->sole()->label)->toBe('Lidl');
})->with(['lidl.nl', 'boodschaapje.nl']);

it('suggests the shop again after Undo', function (): void {
    $product = hidingProduct();
    $this->actingAs($product->user()->sole());

    $this->post(route('app.hidden-shops.store'), ['host' => 'spar.nl']);
    expect(panelChains($product))->not->toContain('SPAR');

    $this->delete(route('app.hidden-shops.destroy'), ['host' => 'spar.nl'])->assertRedirect();

    expect(panelChains($product))->toContain('SPAR')
        ->and(HiddenShop::query()->count())->toBe(0);
});

it('hides a shop for this account only', function (): void {
    $product = hidingProduct();
    $someoneElse = hidingProduct();
    HiddenShop::hide($someoneElse->user()->sole(), 'spar.nl');

    expect(panelChains($product))->toContain('SPAR');
});

it('refuses a host that is no host', function (): void {
    $product = hidingProduct();
    $this->actingAs($product->user()->sole());

    $this->postJson(route('app.hidden-shops.store'), ['host' => '   '])->assertUnprocessable();

    expect(HiddenShop::query()->count())->toBe(0);
});

it('stops showing a web suggestion already found at a hidden shop', function (): void {
    $product = hidingProduct(shopChecks: true);
    WebShopFinding::query()->forceCreate([
        'product_id' => $product->id,
        'url' => 'https://www.koffie.test/p/1',
        'url_hash' => hash('sha256', 'koffie'),
        'host' => 'koffie.test',
        'search_title' => 'Beemster',
        'second_chance' => 0.9,
        'status' => WebFindingStatus::Proposed,
        'fingerprint' => WebShopFinding::fingerprintFor($product),
    ]);
    expect(WebShopFinding::shownFor($product))->toHaveCount(1);

    HiddenShop::hide($product->user()->sole(), 'koffie.test');

    expect(WebShopFinding::shownFor($product->refresh()))->toBeEmpty();
});

it('hides a shop from the dashboard suggestions', function (): void {
    $product = hidingProduct();
    $this->actingAs($product->user()->sole());

    expect(data_get(dashboardSuggestedShops(), 'products.*.shops.*.shop.name'))->toContain('SPAR', 'AH');

    $this->from(route('app.dashboard'))->post(route('app.hidden-shops.store'), ['host' => 'spar.nl'])->assertRedirect(route('app.dashboard'));

    expect(data_get(dashboardSuggestedShops(), 'products.*.shops.*.shop.name'))->toContain('AH')->not->toContain('SPAR');
});

it('lists the hidden shops in settings, and Show again brings one back', function (): void {
    $user = User::factory()->create();
    HiddenShop::hide($user, 'www.spar.nl');
    HiddenShop::hide($user, 'koffie.test');
    HiddenShop::hide(User::factory()->create(), 'vomar.nl');
    $this->actingAs($user);

    $this->get(route('product-features.edit'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->has('hiddenShops', 2)
            ->where('hiddenShops', fn (Collection $shops): bool => $shops->pluck('host', 'label')->all() === ['koffie.test' => 'koffie.test', 'SPAR' => 'spar.nl']));

    $this->from(route('product-features.edit'))
        ->delete(route('app.hidden-shops.destroy'), ['host' => 'spar.nl'])
        ->assertRedirect(route('product-features.edit'));
    // Another account's hidden shop stays hidden.
    $this->delete(route('app.hidden-shops.destroy'), ['host' => 'vomar.nl']);

    expect(HiddenShop::query()->where('host', 'vomar.nl')->exists())->toBeTrue()
        ->and(HiddenShop::query()->where('user_id', $user->id)->pluck('host')
            ->all())
        ->toBe(['koffie.test']);
});

it('stops showing a web suggestion already found on a host later listed as not a shop', function (): void {
    $product = hidingProduct(shopChecks: true);
    WebShopFinding::query()->forceCreate([
        'product_id' => $product->id,
        'url' => 'https://ingredientenlijst.nl/product/100006034',
        'url_hash' => hash('sha256', 'ingredientenlijst'),
        'host' => 'ingredientenlijst.nl',
        'search_title' => 'Beemster',
        'second_chance' => 0.9,
        'status' => WebFindingStatus::Proposed,
        'fingerprint' => WebShopFinding::fingerprintFor($product),
    ]);

    expect(WebShopFinding::shownFor($product))->toBeEmpty();
});

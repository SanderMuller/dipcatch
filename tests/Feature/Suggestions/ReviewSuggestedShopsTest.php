<?php declare(strict_types=1);

use App\Enums\WebFindingStatus;
use App\Models\CatalogueLink;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopSuggestionDismissal;
use App\Models\User;
use App\Models\WebShopFinding;
use App\Support\DashboardSuggestions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\getJson;

beforeEach(function (): void {
    Cache::flush();
    Http::preventStrayRequests();
    seedChains();
});

function reviewProduct(User $user, string $title): Product
{
    $product = Product::factory()->for($user)->create(['title' => $title, 'currency' => 'EUR']);
    Shop::factory()->for($product)->create(['url' => 'https://tracked.test/p/' . hash('sha256', $title), 'pack_quantity' => '150.00', 'pack_unit' => 'g']);

    return $product->refresh();
}

/**
 * Two dashboard suggestions for a cheese and one for a coffee.
 *
 * @return array{0: User, 1: Product, 2: Product}
 */
function reviewQueueFixture(): array
{
    $user = User::factory()->create();
    $cheese = reviewProduct($user, 'Beemster Extra belegen 48+ plakken');
    seedRow('ah', 'Beemster Extra belegen 48+ plakken', '150 g', '3.49', link: 'beemster-ah');
    seedRow('spar', 'Beemster Extra belegen 48+ plakken', '150 g', '3.69', link: 'beemster-spar');
    $coffee = reviewProduct($user, 'Douwe Egberts Aroma Rood bonen');
    seedRow('jumbo', 'Douwe Egberts Aroma Rood bonen', '150 g', '6.49', link: 'de-rood');
    test()->actingAs($user);

    return [$user, $cheese, $coffee];
}

/** @return list<string> */
function dashboardHosts(User $user, Product $product): array
{
    return array_values(array_map(
        static fn (array $row): string => $row['host'],
        array_filter(app(DashboardSuggestions::class)->forUser($user), static fn (array $row): bool => $row['product']->is($product)),
    ));
}

/**
 * The suggestions the dialog walks, starting at one.
 *
 * @return array<array-key, mixed>
 */
function reviewItems(Product $product, string $host): array
{
    return getJson(route('app.shop-review', ['product' => $product->id, 'host' => $host]))->assertOk()->collect('items')->all();
}

it('starts at the chosen shop, then the same product\'s other shops, then the next product', function (): void {
    [$user, $cheese, $coffee] = reviewQueueFixture();
    [$first, $second] = dashboardHosts($user, $cheese);

    expect(reviewItems($cheese, $second))->toHaveCount(3)->sequence(
        fn ($item) => $item->toMatchArray(['host' => $second, 'productId' => $cheese->id]),
        fn ($item) => $item->toMatchArray(['host' => $first, 'productId' => $cheese->id]),
        fn ($item) => $item->toMatchArray(['host' => 'jumbo.com', 'productId' => $coffee->id, 'chain' => 'jumbo', 'findingId' => null]),
    );
});

it('gives the product as it is now, with the shops it is tracked at', function (): void {
    [, $cheese] = reviewQueueFixture();
    $cheese->shops()->sole()->update(['current_price' => '3.10']);
    $cheese->refresh()->recomputeCheapestShop();

    $review = $this->getJson(route('app.shop-review.product', $cheese))->assertOk();

    expect($review->json())->toMatchArray(['title' => 'Beemster Extra belegen 48+ plakken', 'size' => '150 g', 'cheapest' => '€3.10 at tracked.test', 'currency' => 'EUR'])
        ->and($review->json('shops'))->toHaveCount(1)
        ->and($review->json('shops.0'))->toMatchArray(['size' => '150 g', 'price' => '€3.10']);
});

it('has nothing to review for a product paused while the dialog was open, or for another account\'s', function (): void {
    [, $cheese] = reviewQueueFixture();
    $foreign = reviewProduct(User::factory()->create(), 'Someone else\'s cheese');

    $cheese->update(['active' => false]);

    $this->getJson(route('app.shop-review.product', $cheese))->assertNotFound();
    $this->getJson(route('app.shop-review.product', $foreign))->assertNotFound();
});

it('gives no items when the chosen suggestion is no longer on the list, and never another account\'s product', function (): void {
    [, $cheese] = reviewQueueFixture();

    expect(reviewItems($cheese, 'gone.example'))->toBeEmpty();

    $this->actingAs(User::factory()->create());

    expect(reviewItems($cheese, 'ah.nl'))->toBeEmpty();
});

it('hides a declined dataset suggestion for the product', function (): void {
    $product = reviewProduct(User::factory()->create(), 'Beemster Extra belegen 48+ plakken');
    $this->actingAs($product->user()->sole());

    $this->post(route('app.products.suggestions.dismiss', $product), ['chain' => 'ah', 'external_id' => 'beemster-ah'])->assertRedirect();

    expect(ShopSuggestionDismissal::query()->where('product_id', $product->id)->where('chain', 'ah')->where('external_id', 'beemster-ah')->exists())->toBeTrue();
});

it('dismisses a declined web suggestion, only for its own product', function (): void {
    $product = reviewProduct(User::factory()->create(), 'Beemster Extra belegen 48+ plakken');
    $other = reviewProduct(User::factory()->create(), 'Douwe Egberts Aroma Rood bonen');
    $finding = fn (Product $for): int => WebShopFinding::query()->forceCreate([
        'product_id' => $for->id,
        'url' => 'https://kaas.example/p/1',
        'url_hash' => hash('sha256', 'kaas.example' . $for->id),
        'host' => 'kaas.example',
        'search_title' => 'Beemster at kaas.example',
        'status' => WebFindingStatus::Proposed,
        'fingerprint' => WebShopFinding::fingerprintFor($for),
    ])->id;
    $own = $finding($product);
    $foreign = $finding($other);
    $this->actingAs($product->user()->sole());

    $this->post(route('app.products.findings.dismiss', [$product, $own]))->assertRedirect();
    $this->post(route('app.products.findings.dismiss', [$product, $foreign]))->assertNotFound();

    expect(WebShopFinding::query()->findOrFail($own)->dismissed_at)->not->toBeNull()
        ->and(WebShopFinding::query()->findOrFail($foreign)->dismissed_at)->toBeNull();
});

/** A proposed web suggestion at `https://kaas.example/shop/beemster-extra-belegen-plakken`. */
function reviewFinding(Product $product): WebShopFinding
{
    return WebShopFinding::query()->forceCreate([
        'product_id' => $product->id,
        'url' => 'https://kaas.example/shop/beemster-extra-belegen-plakken',
        'url_hash' => hash('sha256', 'kaas.example' . $product->id),
        'host' => 'kaas.example',
        'search_title' => 'Beemster at kaas.example',
        'status' => WebFindingStatus::Proposed,
        'fingerprint' => WebShopFinding::fingerprintFor($product),
    ]);
}

it('drops a web suggestion whose page is gone, and says so instead of asking for a selector', function (mixed $answer): void {
    config()->set('services.typesafe.key', 'test-key');
    $user = User::factory()->create(['shop_checks' => true]);
    subscribeUser($user);
    $product = reviewProduct($user, 'Beemster Extra belegen 48+ plakken');
    $finding = reviewFinding($product);
    $this->actingAs($user);
    expect(dashboardHosts($user, $product))->toBe(['kaas.example']);
    Http::fake([
        'https://kaas.example/robots.txt' => Http::response('', 404),
        $finding->url => $answer,
        'https://kaas.example/shop/' => Http::response('<html>a list of other products</html>'),
    ]);

    probeShop($finding->url, $product, ['finding_id' => $finding->id])->assertOk()
        ->assertJsonPath('state', 'error')
        ->assertJsonPath('error.gone', true)
        ->assertJsonPath('error.message', 'The shop no longer has this page. It may have stopped selling the product, or moved it to another link.');

    expect($finding->refresh()->status)->toBe(WebFindingStatus::Unreadable)
        ->and(WebShopFinding::shownFor($product))->toBeEmpty()
        // Past the list the dashboard keeps for a few minutes.
        ->and(dashboardHosts($user, $product))->toBeEmpty();
})->with([
    'a redirect to the shop page' => [fn () => Http::response('', 302, ['Location' => 'https://kaas.example/shop/'])],
    'a 404' => [fn () => Http::response('', 404)],
    'a 410' => [fn () => Http::response('', 410)],
]);

it('reads the address of the finding, not the one the browser sends', function (): void {
    $product = reviewProduct(User::factory()->create(), 'Beemster Extra belegen 48+ plakken');
    $finding = reviewFinding($product);
    $finding->forceFill(['add_url' => 'https://kaas.example/shop/beemster-plakken'])->save();
    $this->actingAs($product->user()->sole());
    Http::fake(['https://kaas.example/robots.txt' => Http::response('', 404), 'https://kaas.example/shop/beemster-plakken' => Http::response('', 503), '*' => Http::response('', 404)]);

    probeShop('https://kaas.example/shop/something-else', $product, ['finding_id' => $finding->id])->assertOk()->assertJsonPath('error.gone', false);

    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'something-else'));
    expect($finding->refresh()->status)->toBe(WebFindingStatus::Proposed);
});

it('drops a web suggestion whose page is gone once a variant is chosen on it', function (): void {
    $product = reviewProduct(User::factory()->create(), 'Beemster Extra belegen 48+ plakken');
    $finding = reviewFinding($product);
    $this->actingAs($product->user()->sole());
    Http::fake(['https://kaas.example/robots.txt' => Http::response('', 404), $finding->url => Http::response('', 404)]);

    probeShop($finding->url, $product, ['finding_id' => $finding->id, 'variant_key' => 'large'])->assertOk()->assertJsonPath('error.gone', true);

    expect($finding->refresh()->status)->toBe(WebFindingStatus::Unreadable);
});

it('keeps a web suggestion whose shop refuses or has a problem', function (int $status): void {
    $product = reviewProduct(User::factory()->create(), 'Beemster Extra belegen 48+ plakken');
    $finding = reviewFinding($product);
    $this->actingAs($product->user()->sole());
    Http::fake(['https://kaas.example/robots.txt' => Http::response('', 404), $finding->url => Http::response('', $status)]);

    probeShop($finding->url, $product, ['finding_id' => $finding->id])->assertOk()
        ->assertJsonPath('state', 'error')
        ->assertJsonPath('error.gone', false);

    expect($finding->refresh()->status)->toBe(WebFindingStatus::Proposed);
})->with([403, 503]);

it('takes a dataset suggestion that is gone off the dashboard at once, past the cached list', function (Closure $answer): void {
    [$user, $cheese] = reviewQueueFixture();
    $row = collect(app(DashboardSuggestions::class)->forUser($user))->firstOrFail(fn (array $row): bool => $row['product']->is($cheese) && $row['host'] === 'spar.nl');
    Http::fake([$row['url'] => $answer(dirname((string) $row['url']) . '/'), 'https://www.spar.nl/robots.txt' => Http::response('', 404), '*' => Http::response('<html>a list of other products</html>')]);

    probeShop($row['url'], $cheese)->assertOk()->assertJsonPath('error.gone', true);

    // The dashboard draws its list again in a request of its own.
    app()->forgetScopedInstances();

    expect(dashboardHosts($user, $cheese))->not->toContain('spar.nl')->not->toBeEmpty()
        ->and(CatalogueLink::query()->where('chain', 'spar')->where('external_id', 'beemster-spar')->sole()->alive)->toBeFalse();
})->with([
    'a 404' => [fn (string $parent) => Http::response('', 404)],
    'a redirect to the page above it' => [fn (string $parent) => Http::response('', 302, ['Location' => $parent])],
]);

it('leaves the suggestions of others alone when a pasted link is gone', function (): void {
    [$user, $cheese] = reviewQueueFixture();
    $foreign = reviewFinding(reviewProduct(User::factory()->create(), 'Someone else\'s cheese'));
    $hosts = dashboardHosts($user, $cheese);
    Http::fake(['*' => Http::response('', 404)]);

    probeShop('https://shop.example.com/p/1', $cheese, ['finding_id' => $foreign->id])->assertOk()->assertJsonPath('error.gone', true);
    app()->forgetScopedInstances();

    expect($foreign->refresh()->status)->toBe(WebFindingStatus::Proposed)
        ->and(CatalogueLink::query()->count())->toBe(0)
        ->and(dashboardHosts($user, $cheese))->toBe($hosts);
});

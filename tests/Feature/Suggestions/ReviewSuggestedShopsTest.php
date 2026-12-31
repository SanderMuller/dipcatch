<?php declare(strict_types=1);

use App\Enums\WebFindingStatus;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopSuggestionDismissal;
use App\Models\User;
use App\Models\WebShopFinding;
use App\Support\DashboardSuggestions;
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

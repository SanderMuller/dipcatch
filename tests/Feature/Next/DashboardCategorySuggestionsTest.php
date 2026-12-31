<?php declare(strict_types=1);

use App\Actions\Products\CategoriseProduct;
use App\Enums\CategorySource;
use App\Enums\ProductCategory;
use App\Http\Web\UncategorisedProductsPresenter;
use App\Models\Product;
use App\Models\User;
use App\Services\TypeSafe\TypeSafeClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Cache::flush();
});

it('lists products without a category, the ones with a suggestion first', function (): void {
    $user = User::factory()->create();
    Product::factory()->for($user)->create(['title' => 'Newest without a suggestion', 'created_at' => now()]);
    Product::factory()->for($user)->create(['title' => 'Older granola', 'suggested_category' => ProductCategory::Bakery, 'created_at' => now()->subWeek()]);
    Product::factory()->for($user)->categorised(ProductCategory::CoffeeTea)->create(['title' => 'Aroma Rood']);
    Product::factory()->for($user)->create(['title' => 'Left out on purpose', 'category_set_by' => CategorySource::User]);
    Product::factory()->create(['title' => 'Somebody elses product']);

    $this->actingAs($user);

    $uncategorised = dashboardProp('uncategorised');

    expect(array_column(rowsOf($uncategorised['products']), 'suggested', 'title'))->toBe(['Older granola' => 'Bread, bakery & cereals', 'Newest without a suggestion' => null])
        ->and($uncategorised['hasMore'])->toBeFalse();
});

it('shows three, and links to the rest in the product list', function (): void {
    $user = User::factory()->create();
    Product::factory()->for($user)->count(4)->create();

    $this->actingAs($user);

    expect(dashboardProp('uncategorised.products'))->toHaveCount(3)
        ->and(dashboardProp('uncategorised.hasMore'))->toBeTrue()
        // Where the link leads.
        ->and(listedTitles(['category' => 'none']))->toHaveCount(4);
});

it('leaves out a product whose category is still being worked out', function (): void {
    config()->set('services.typesafe.key', 'test-key');
    $user = User::factory()->create(['auto_categories' => true]);
    subscribeUser($user);
    $product = Product::factory()->for($user)->create(['title' => 'Just added']);
    // Marks it pending; the categorisation itself waits for the request to end.
    CategoriseProduct::afterResponseFor($product);

    $this->actingAs($user);

    expect(dashboardProp('uncategorised'))->toBeNull();
});

it('files a product under its suggestion, a chosen category, or none, as the person’s choice', function (string $method, string $route, array $input, ?ProductCategory $expected): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['suggested_category' => ProductCategory::Bakery]);

    $this->actingAs($user);

    $this->from(route('app.dashboard'))
        ->json($method, route($route, $product), $input)
        ->assertRedirect(route('app.dashboard'));

    expect(dashboardProp('uncategorised'))->toBeNull();

    $product->refresh();

    expect($product->category)->toBe($expected)
        ->and($product->category_set_by)->toBe(CategorySource::User)
        ->and($product->suggested_category)->toBeNull();
})->with([
    'the suggestion' => ['POST', 'app.products.category.accept', [], ProductCategory::Bakery],
    'another category' => ['PUT', 'app.products.category.update', ['category' => ProductCategory::CoffeeTea->value], ProductCategory::CoffeeTea],
    'no category' => ['DELETE', 'app.products.category.destroy', [], null],
]);

it('sends the category menu once, with every category, and each product a menu that fills it in for that product', function (): void {
    $user = User::factory()->create();
    $products = Product::factory()->for($user)->count(3)->create();

    $this->actingAs($user);

    $expected = array_map(static fn (ProductCategory $category): string => $category->value, array_merge(...array_values(ProductCategory::grouped())));
    $uncategorised = dashboardProp('uncategorised');

    expect(data_get($uncategorised, 'categoryGroups.*.options.*.value'))->toBe($expected)
        ->and(data_get($uncategorised['products'], '*.id'))->toEqualCanonicalizing($products->modelKeys())
        // Once for the list, not once per product.
        ->and(array_keys(rowsOf($uncategorised['products'])[0]))->toBe(['id', 'title', 'image', 'suggested']);
});

it('shows the category menu in the language of the page', function (): void {
    $user = User::factory()->create();
    Product::factory()->for($user)->create();
    $this->actingAs($user);

    expect(data_get(dashboardProp('uncategorised'), 'categoryGroups.*.options.*.label'))->toContain('Bread, bakery & cereals');

    app('translator')->addLines(['*.Bread, bakery & cereals' => 'Brood en ontbijt'], 'xx');
    app()->setLocale('xx');

    expect(data_get(UncategorisedProductsPresenter::of($user), 'categoryGroups.*.options.*.label'))
        ->toContain('Brood en ontbijt')
        ->not->toContain('Bread, bakery & cereals');
});

it('refuses an unknown category', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create();

    $this->actingAs($user);

    $this->putJson(route('app.products.category.update', $product), ['category' => 'not-a-category'])->assertJsonValidationErrors('category');

    expect($product->refresh()->category_set_by)->toBeNull();
});

it('refuses to file another account’s product', function (): void {
    $product = Product::factory()->create(['suggested_category' => ProductCategory::Bakery]);

    $this->actingAs(User::factory()->create());

    $this->post(route('app.products.category.accept', $product))->assertNotFound();
    $this->put(route('app.products.category.update', $product), ['category' => ProductCategory::CoffeeTea->value])->assertNotFound();
    $this->delete(route('app.products.category.destroy', $product))->assertNotFound();

    expect($product->refresh()->category)->toBeNull()
        ->and($product->category_set_by)->toBeNull();
});

it('sits on the dashboard', function (): void {
    $user = User::factory()->create();
    Product::factory()->for($user)->create(['title' => 'Unsorted thing']);

    $this->actingAs($user);

    expect(data_get(dashboardProp('uncategorised'), 'products.*.title'))->toBe(['Unsorted thing']);
});

it('lets a Pro account ask for a suggestion, and keeps it on the product', function (): void {
    config()->set('services.typesafe.key', 'test-key');
    Http::fake([TypeSafeClient::ENDPOINT => Http::response(typesafeAnswer(['food' => 0.95, 'home' => 0.05], ['food' => ['coffee_tea' => 0.95, 'pantry' => 0.05]]))]);
    $user = User::factory()->create();
    subscribeUser($user);
    $product = Product::factory()->for($user)->create(['title' => 'Aroma Rood 500 g']);

    $this->actingAs($user);

    expect(dashboardProp('uncategorised.canSuggest'))->toBeTrue();

    $this->postJson(route('app.products.category-suggestion.store', $product))->assertOk()->assertJsonPath('message', null);

    expect(dashboardProp('uncategorised.products.0.suggested'))->toBe('Coffee & tea')
        ->and($product->refresh()->suggested_category)->toBe(ProductCategory::CoffeeTea)
        ->and($product->category)->toBeNull();
});

it('says why no suggestion came', function (): void {
    config()->set('services.typesafe.key', 'test-key');
    Http::fake([TypeSafeClient::ENDPOINT => Http::response([], 500)]);
    $user = User::factory()->create();
    subscribeUser($user);
    $product = Product::factory()->for($user)->create();

    $this->actingAs($user);

    $this->postJson(route('app.products.category-suggestion.store', $product))
        ->assertOk()
        ->assertJsonPath('message', 'No suggestion right now. Try again in a moment.');

    expect($product->refresh()->suggested_category)->toBeNull();
});

it('offers no suggestion button to a free account, and asks nothing for it', function (): void {
    config()->set('services.typesafe.key', 'test-key');
    Http::fake();
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create();

    $this->actingAs($user);

    expect(dashboardProp('uncategorised.canSuggest'))->toBeFalse();

    $this->postJson(route('app.products.category-suggestion.store', $product));

    Http::assertNothingSent();
});

it('leaves a product alone that got a category elsewhere since the page loaded', function (string $method, string $route): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->categorised(ProductCategory::CoffeeTea)->create(['suggested_category' => ProductCategory::Bakery]);

    $this->actingAs($user)->json($method, route($route, $product))->assertRedirect();

    expect($product->refresh()->category)->toBe(ProductCategory::CoffeeTea);
})->with([
    'the suggestion' => ['POST', 'app.products.category.accept'],
    'no category' => ['DELETE', 'app.products.category.destroy'],
]);

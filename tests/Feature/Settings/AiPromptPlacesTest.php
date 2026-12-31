<?php declare(strict_types=1);

use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    config()->set('services.typesafe.key', 'test-key');
    config()->set('services.serper.key', 'test-key');
    config()->set('dipcatch.web_discovery.enabled', true);
    app()->forgetScopedInstances();
});

/**
 * @param  array<model-property<User>, mixed>  $attributes
 */
function placesProUser(array $attributes = []): User
{
    $user = User::factory()->create(['ai_offer_shown_at' => now(), ...$attributes]);
    subscribeUser($user);

    return $user->refresh();
}

/**
 * A product at one shop with its pack size stated, and `$more` shops after it.
 *
 * @param  list<array<model-property<Shop>, mixed>>  $more
 */
function placesProduct(User $user, string $currency = 'EUR', array $more = []): Product
{
    $product = Product::factory()->for($user)->create(['currency' => $currency, 'category' => null]);
    Shop::factory()->for($product)->create(['url' => 'https://a.test/p/1', 'currency' => $currency, 'current_price' => '4.00', 'pack_quantity' => '500.00', 'pack_unit' => 'g']);

    foreach ($more as $index => $attributes) {
        Shop::factory()->for($product)->create(['url' => "https://b{$index}.test/p/1", 'currency' => $currency, 'current_price' => '4.20', ...$attributes]);
    }

    $product->refresh()->recomputeCheapestShop();

    return $product->refresh();
}

test('the shop suggestions offer the web search where it could run', function (): void {
    $user = placesProUser();
    $this->actingAs($user);

    expect(shopSuggestions(placesProduct($user))['aiPrompt'])->toMatchArray(['place' => 'shop_suggestions'])
        ->and(shopSuggestions(placesProduct($user, currency: 'SEK'))['aiPrompt'])
        ->toBeNull();

    $user->forceFill(['shop_checks' => true])->save();
    expect(shopSuggestions(placesProduct($user))['aiPrompt'])->toBeNull();
});

test('the wizard\'s shops step offers the web search to a Pro account with shop checks off', function (): void {
    $user = placesProUser();
    $this->actingAs($user);
    $product = placesProduct($user);

    wizardStep($product, 2)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('aiPrompt.place', 'wizard_shops')
        // The suggestions below offer the same feature: once on a page is enough.
        ->loadDeferredProps(fn (AssertableInertia $loaded): AssertableInertia => $loaded->where('shopSuggestions.aiPrompt', null)));

    app()->forgetScopedInstances();
    expect(wizardStep(placesProduct($user, currency: 'SEK'), 2)->inertiaProps('aiPrompt'))->toBeNull();
});

test('the dashboard suggestions offer the web search to an account with a product it could search for', function (): void {
    $user = placesProUser();
    $this->actingAs($user);
    placesProduct($user, currency: 'SEK');

    expect(dashboardSuggestedShops()['aiPrompt'])->toBeNull();

    placesProduct($user);

    expect(dashboardSuggestedShops()['aiPrompt'])->toMatchArray(['place' => 'dashboard_suggestions']);
});

test('the product page offers the check where a shop leaves its pack size in doubt', function (): void {
    // The suggestions panel comes first on the page and would take the one shop-check prompt.
    $user = placesProUser(['ai_prompt_dismissals' => ['shop_suggestions' => now()->toIso8601String()]]);
    $this->actingAs($user);

    openProductPage(placesProduct($user, more: [['pack_quantity' => null, 'pack_unit' => null]]))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('shops.sizeInDoubt', true)
        ->loadDeferredProps(fn (AssertableInertia $page): AssertableInertia => $page->where('packSizePrompt.place', 'pack_size')));

    // The page shows the offer only beside a size in doubt.
    openProductPage(placesProduct($user, more: [['pack_quantity' => '500.00', 'pack_unit' => 'g']]))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('shops.sizeInDoubt', false));
});

test('editing a product without a category offers automatic categories to Pro only', function (): void {
    $pro = placesProUser();
    $this->actingAs($pro);
    expect($this->get(route('app.products.edit', placesProduct($pro)))->assertOk()->inertiaProps('categoryHelp.aiPrompt'))->toMatchArray(['place' => 'product_category']);

    app()->forgetScopedInstances();
    $free = User::factory()->create();
    $this->actingAs($free);
    expect($this->get(route('app.products.edit', placesProduct($free)))->assertOk()->inertiaProps('categoryHelp'))->toMatchArray(['canAsk' => false, 'aiPrompt' => null]);
});

test('an owner abroad is offered the web search for a product in the currency of their country', function (): void {
    $user = placesProUser(['country' => 'se']);
    $this->actingAs($user);

    expect(shopSuggestions(placesProduct($user, currency: 'SEK'))['aiPrompt'])->toMatchArray(['place' => 'shop_suggestions'])
        ->and(shopSuggestions(placesProduct($user))['aiPrompt'])
        ->toBeNull();
});

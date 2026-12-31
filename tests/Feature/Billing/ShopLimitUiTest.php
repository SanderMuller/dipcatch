<?php declare(strict_types=1);

use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

function shopLimitOwner(int $shops): User
{
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'currency' => 'EUR']);
    Shop::factory()->count($shops)->create(['product_id' => $product->id]);

    test()->actingAs($user);

    return $user;
}

function shopLimitProduct(User $user): Product
{
    return Product::query()->where('user_id', $user->id)->firstOrFail();
}

it('keeps the shop count for the add form rather than showing it beside the button', function (): void {
    $product = shopLimitProduct(shopLimitOwner(2));

    // Beside a closed button the count read as a tally of the suggestions
    // underneath it, so it is revealed with the form instead.
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('shops.canAdd', true)
        ->where('shops.limit', 4)
        ->where('product.shopCount', 2)
        ->where('addShop.open', false));
});

it('takes the add button away at the limit rather than refusing on confirm', function (): void {
    $product = shopLimitProduct(shopLimitOwner(4));

    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('shops.canAdd', false)
        ->where('shops.limit', 4)
        ->where('product.shopCount', 4));
});

it('says so plainly on a product that already sits over the limit', function (): void {
    // Shops added before the plan existed are kept, so a free account can
    // legitimately hold more than the limit allows.
    $product = shopLimitProduct(shopLimitOwner(5));

    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('shops.canAdd', false)
        ->where('product.shopCount', 5));
});

it('gives a pro account the button with no count', function (): void {
    $user = shopLimitOwner(9);
    subscribeUser($user);

    openProductPage(shopLimitProduct($user))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('shops.canAdd', true)
        ->where('shops.limit', null));
});

it('replaces the create button with a way forward at the product limit', function (): void {
    $user = User::factory()->create();
    Product::factory()->count(20)->create(['user_id' => $user->id]);

    $this->actingAs($user);

    expect(productList()->inertiaProps('canAddProduct'))->toBeFalse();
});

it('keeps the create button below the product limit', function (): void {
    $user = User::factory()->create();
    Product::factory()->count(19)->create(['user_id' => $user->id]);

    $this->actingAs($user);

    expect(productList()->inertiaProps('canAddProduct'))->toBeTrue();
});

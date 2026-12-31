<?php declare(strict_types=1);

use App\Models\Product;
use App\Models\Shop;
use App\Models\User;

test('the owner can remove a shop from the product', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create();
    $shop = Shop::factory()->for($product)->create();

    $this->actingAs($user);

    expect(shopRowOn(openProductPage($product), $shop->host))->toHaveKey('id', $shop->id);

    $this->delete(route('app.products.shops.destroy', [$product, $shop]))->assertRedirect();

    expect(Shop::query()->whereKey($shop->id)->exists())->toBeFalse();
});

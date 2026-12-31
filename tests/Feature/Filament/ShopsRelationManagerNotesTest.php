<?php declare(strict_types=1);

use App\Models\Product;
use App\Models\Shop;
use App\Models\User;

test('edit_notes action saves a note on the shop', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create();
    $shop = Shop::factory()->for($product)->create(['notes' => null]);

    $this->actingAs($user);

    $this->patch(route('app.products.shops.notes', [$product, $shop]), ['notes' => "ships only to NL\ncoupon CODE10"])
        ->assertInertiaFlash('message', 'Notes saved');

    expect($shop->fresh()->notes)->toBe("ships only to NL\ncoupon CODE10");
});

test('cannot edit notes on a shop that belongs to a different user\'s product', function (): void {
    $owner = User::factory()->create();
    $ownerProduct = Product::factory()->for($owner)->create();

    $stranger = User::factory()->create();
    $strangerProduct = Product::factory()->for($stranger)->create();
    $strangerShop = Shop::factory()->for($strangerProduct)->create(['notes' => 'private']);

    $this->actingAs($owner);

    // The address names both the product and the shop, so either can be
    // swapped for one that is not this account's.
    $this->patch(route('app.products.shops.notes', [$ownerProduct, $strangerShop]), ['notes' => 'hacked'])->assertNotFound();
    $this->patch(route('app.products.shops.notes', [$strangerProduct, $strangerShop]), ['notes' => 'hacked'])->assertNotFound();

    expect($strangerShop->fresh()->notes)->toBe('private');
});

test('edit_notes with an empty string clears the note back to null', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create();
    $shop = Shop::factory()->for($product)->create(['notes' => 'temporary']);

    $this->actingAs($user);

    $this->patch(route('app.products.shops.notes', [$product, $shop]), ['notes' => '   '])
        ->assertInertiaFlash('message', 'Notes saved');

    expect($shop->fresh()->notes)->toBeNull();
});

test('the notes indicator shows only for a shop with non-empty notes', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create();
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1', 'notes' => 'has a note']);
    Shop::factory()->for($product)->create(['url' => 'https://jumbo.com/p/1', 'notes' => '']);
    Shop::factory()->for($product)->create(['url' => 'https://dirk.nl/p/1', 'notes' => null]);

    $this->actingAs($user);

    $page = openProductPage($product);

    // The page marks a row whose notes are not empty.
    expect(shopRowOn($page, 'ah.nl')['notes'])->toBe('has a note')
        ->and(shopRowOn($page, 'jumbo.com')['notes'])->toBeEmpty()
        ->and(shopRowOn($page, 'dirk.nl')['notes'])->toBeEmpty();
});

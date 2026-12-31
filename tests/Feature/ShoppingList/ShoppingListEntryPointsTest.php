<?php declare(strict_types=1);

use App\Http\Web\Data\ShoppingMenu;
use App\Http\Web\ShellPresenter;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

/**
 * @param  array<model-property<Product>, mixed>  $attributes
 */
function entryPointProduct(User $user, string $title, array $attributes = [], string $host = 'ah.nl'): Product
{
    $product = Product::factory()->for($user)->create(['title' => $title, 'currency' => 'EUR', ...$attributes]);
    Shop::factory()->for($product)->create(['url' => 'https://' . $host . '/p/' . Str::slug($title), 'current_price' => '2.49', 'currency' => 'EUR']);
    $product->refresh()->recomputeCheapestShop();

    return $product->refresh();
}

it('adds a product to the list from its page, and the button changes at once', function (): void {
    $user = User::factory()->create();
    $product = entryPointProduct($user, 'Coffee');

    $this->actingAs($user);

    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('product.onList', false));

    $this->from(route('app.products.show', $product))
        ->post(route('app.shopping-list.items.store', $product))
        ->assertRedirect(route('app.products.show', $product));

    expect($product->refresh()->isOnShoppingList())->toBeTrue();
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('product.onList', true)
        // The menu in the header follows at once.
        ->where('shoppingMenu.openCount', 1));

    $this->delete(route('app.shopping-list.items.destroy', $product))->assertRedirect();

    expect($product->refresh()->isOnShoppingList())->toBeFalse();
    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('product.onList', false));
});

it('refuses to change the list for a product the signed-in account does not own', function (): void {
    $owner = User::factory()->create();
    $product = entryPointProduct($owner, 'Coffee');

    $listed = entryPointProduct($owner, 'Tea', ['listed_at' => now()]);

    $this->actingAs(User::factory()->create());
    $this->post(route('app.shopping-list.items.store', $product))->assertNotFound();
    $this->delete(route('app.shopping-list.items.destroy', $listed))->assertNotFound();

    expect($product->refresh()->isOnShoppingList())->toBeFalse()
        ->and($listed->refresh()->isOnShoppingList())->toBeTrue();
});

it('un-crosses a crossed-off product that is added again from its page', function (): void {
    $user = User::factory()->create();
    $product = entryPointProduct($user, 'Coffee');
    $product->addToShoppingList();
    $product->setCrossedOff(crossedOff: true);

    $this->actingAs($user);

    // On the list, so the first toggle takes it off; the second puts it back open.
    $this->delete(route('app.shopping-list.items.destroy', $product))->assertRedirect();
    $this->post(route('app.shopping-list.items.store', $product))->assertRedirect();

    expect($product->refresh()->isOnShoppingList())->toBeTrue()
        ->and($product->isCrossedOff())->toBeFalse();
});

it('marks a listed product on its card, and no other', function (): void {
    $user = User::factory()->create();
    entryPointProduct($user, 'Listed coffee', ['listed_at' => now()]);
    entryPointProduct($user, 'Plain tea');

    $this->actingAs($user);

    expect(listedCard('Listed coffee'))->toHaveKey('onList', true)
        ->and(listedCard('Plain tea'))->toHaveKey('onList', false);
});

it('shows the open count, the first items and the way to the list in the header', function (): void {
    $user = User::factory()->create();
    entryPointProduct($user, 'Coffee', ['listed_at' => now()]);
    Product::factory()->for($user)->listedAndCrossedOff()->create(['title' => 'Crossed tea']);

    $this->actingAs($user);

    $coffee = Product::query()->where('title', 'Coffee')->firstOrFail();

    $this->get(route('app.changelog'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('shoppingMenu.openCount', 1)
        ->where('shoppingMenu.listedCount', 2)
        ->has('shoppingMenu.items', 1)
        ->where('shoppingMenu.items.0.title', 'Coffee')
        ->where('shoppingMenu.items.0.detail', '€2.49 · Albert Heijn')
        ->where('shoppingMenu.items.0.image', $coffee->safeImageUrl()));
});

it('counts every open item, and lists the first eight', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 10) as $i) {
        entryPointProduct($user, 'Product ' . $i, ['listed_at' => now()->subMinutes(20 - $i)]);
    }

    $this->actingAs($user);

    $menu = ShellPresenter::shoppingMenu($user);

    expect($menu->openCount)->toBe(10)
        ->and(array_column($menu->items, 'title'))->toBe(array_map(static fn (int $i): string => "Product {$i}", range(1, 8)));
});

it('tells an empty list from one where everything is crossed off', function (): void {
    $user = User::factory()->create();

    expect(ShellPresenter::shoppingMenu($user))->toEqual(new ShoppingMenu(listedCount: 0, openCount: 0, crossedIds: [], items: []));

    $crossed = Product::factory()->for($user)->listedAndCrossedOff()->create();

    expect(ShellPresenter::shoppingMenu($user))->toEqual(new ShoppingMenu(listedCount: 1, openCount: 0, crossedIds: [$crossed->id], items: []));
});

it('shows no price in the header for a product no shop sells now', function (): void {
    $user = User::factory()->create();
    entryPointProduct($user, 'Sold out', ['listed_at' => now()])->shops()->update(['current_in_stock' => false]);

    expect(ShellPresenter::shoppingMenu($user)->items[0]->detail)->toBe('No shop sells this now');
});

it('reads the header in the same number of queries however long the list is', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 8) as $i) {
        entryPointProduct($user, 'Product ' . $i, ['listed_at' => now()]);
    }

    DB::enableQueryLog();
    ShellPresenter::shoppingMenu($user);
    $eight = count(array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], '"products"') || str_contains($query['query'], '"shops"')));

    foreach (range(9, 30) as $i) {
        entryPointProduct($user, 'Product ' . $i, ['listed_at' => now()]);
    }

    DB::flushQueryLog();
    ShellPresenter::shoppingMenu($user);
    $thirty = count(array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], '"products"') || str_contains($query['query'], '"shops"')));

    expect($thirty)->toBe($eight)->toBe(4);
});

it('adds and removes a product from its card on the product list', function (): void {
    $user = User::factory()->create();
    $product = entryPointProduct($user, 'Coffee');

    $this->actingAs($user);

    $list = route('app.products.index', ['q' => 'cof']);

    expect(listedCard('Coffee'))->toHaveKey('onList', false);

    // Back to the list as it was narrowed.
    $this->from($list)->post(route('app.shopping-list.items.store', $product))->assertRedirect($list);

    expect($product->refresh()->isOnShoppingList())->toBeTrue()
        ->and(listedCard('Coffee'))->toHaveKey('onList', true);

    $this->from($list)->delete(route('app.shopping-list.items.destroy', $product))->assertRedirect($list);

    expect($product->refresh()->isOnShoppingList())->toBeFalse();
});

it('answers 404 from the card for another account\'s product or a non-UUID id', function (string $id): void {
    $theirs = entryPointProduct(User::factory()->create(), 'Theirs');
    $this->actingAs(User::factory()->create());

    $this->from(route('app.products.index'))
        ->post('/app/shopping-list/' . rawurlencode($id === 'theirs' ? $theirs->id : $id))
        ->assertNotFound();

    expect($theirs->refresh()->isOnShoppingList())->toBeFalse();
})->with(['theirs', "1' OR 1=1"]);

it('crosses an item off from the header and puts it back', function (): void {
    $user = User::factory()->create();
    $coffee = entryPointProduct($user, 'Coffee', ['listed_at' => now()]);
    $this->actingAs($user);

    $this->patch(route('app.shopping-list.items.update', $coffee), ['crossed_off' => true])->assertRedirect();

    expect($coffee->refresh()->isCrossedOff())->toBeTrue()
        ->and(ShellPresenter::shoppingMenu($user))->openCount->toBe(0)->crossedIds->toBe([$coffee->id]);

    $this->patch(route('app.shopping-list.items.update', $coffee), ['crossed_off' => false])->assertRedirect();

    expect($coffee->refresh()->isCrossedOff())->toBeFalse()
        ->and(ShellPresenter::shoppingMenu($user)->openCount)->toBe(1);
});

it('removes an item from the header', function (): void {
    $user = User::factory()->create();
    $coffee = entryPointProduct($user, 'Coffee', ['listed_at' => now()]);

    $this->actingAs($user)->delete(route('app.shopping-list.items.destroy', $coffee))->assertRedirect();

    expect($coffee->refresh()->isOnShoppingList())->toBeFalse();
});

it('will not change another account\'s list', function (string $method): void {
    $theirs = Product::factory()->listed()->create();
    $unlisted = Product::factory()->create();

    $this->actingAs(User::factory()->create());

    foreach ([$theirs->id, $unlisted->id, 'not-a-uuid'] as $id) {
        $this->json($method, "/app/shopping-list/{$id}", ['crossed_off' => true])->assertNotFound();
    }

    expect($theirs->refresh()->isOnShoppingList())->toBeTrue()
        ->and($theirs->isCrossedOff())->toBeFalse()
        ->and($unlisted->refresh()->isOnShoppingList())->toBeFalse();
})->with(['POST', 'PATCH', 'DELETE']);

it('sends the list page and the header the same list after a change in either', function (): void {
    $user = User::factory()->create();
    $product = entryPointProduct($user, 'Coffee', ['listed_at' => now()]);

    // Both change an item with the same request, which leads back to the page it came from.
    $this->actingAs($user)
        ->from(route('app.shopping-list', ['skip' => ['lidl.nl']]))
        ->patch(route('app.shopping-list.items.update', $product), ['crossed_off' => true])
        ->assertRedirect(route('app.shopping-list', ['skip' => ['lidl.nl']]));

    $this->get(route('app.shopping-list'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('list.groups.0.items.0.crossedOff', true)
        ->where('list.openCount', 0)
        ->where('shoppingMenu.openCount', 0)
        ->where('shoppingMenu.crossedIds', [$product->id]));
});

it('keeps showing open items after crossing off as many as the header holds', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 10) as $i) {
        entryPointProduct($user, 'Product ' . $i, ['listed_at' => now()->subMinutes(20 - $i)]);
    }

    $user->products()->oldest('listed_at')->limit(8)->get()->each->setCrossedOff(true);

    expect(array_column(ShellPresenter::shoppingMenu($user)->items, 'title'))->toBe(['Product 9', 'Product 10']);
});

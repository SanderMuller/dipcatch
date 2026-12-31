<?php declare(strict_types=1);

use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

/**
 * A listed product with one shop, sold at `$price`.
 */
function shoppingPageProduct(User $user, string $title, string $host = 'ah.nl', string $price = '1.00'): Product
{
    $product = Product::factory()->for($user)->listed()->create(['title' => $title, 'currency' => 'EUR']);
    Shop::factory()->for($product)->create(['url' => 'https://' . $host . '/p/' . Str::slug($title), 'current_price' => $price, 'currency' => 'EUR']);
    $product->refresh()->recomputeCheapestShop();

    return $product->refresh();
}

/**
 * What the page lists: each shop's host, `null` where there is none, with the titles under it.
 *
 * @param  list<string>  $skip
 * @return array<mixed>
 */
function shoppingGroups(User $user, array $skip = []): array
{
    $groups = test()->actingAs($user)->get(route('app.shopping-list', ['skip' => $skip]))->assertOk()->inertiaProps('list.groups');

    return array_map(static fn (mixed $group): array => [data_get($group, 'shop.host'), data_get($group, 'items.*.title')], Arr::wrap($groups));
}

it('redirects a guest to the login page', function (): void {
    $this->get(route('app.shopping-list'))->assertRedirect(route('login'));
    $this->delete(route('app.shopping-list.clear-crossed-off'))->assertRedirect(route('login'));
});

it('shows the list grouped by shop, with the open count and the price', function (): void {
    $this->travelTo('2026-12-30 12:00:00');
    $user = User::factory()->create();
    shoppingPageProduct($user, 'Coffee', 'ah.nl', '3.49');
    shoppingPageProduct($user, 'Milk', 'jumbo.com', '1.19');

    $this->actingAs($user)
        ->get(route('app.shopping-list'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('shopping-list')
            ->where('list.openCount', 2)
            ->where('list.shopCount', 2)
            ->where('list.groups.0.shop.host', 'ah.nl')
            ->where('list.groups.0.open', 1)
            ->where('list.groups.0.items.0.title', 'Coffee')
            ->where('list.groups.0.items.0.price', '€3.49')
            ->where('list.groups.1.shop.host', 'jumbo.com')
            ->where('list.groups.1.items.0.title', 'Milk')
            ->where('list.groups.1.items.0.price', '€1.19')
            // The date a printed list carries.
            ->where('today', 'Wednesday 30 December 2026'));
});

it('sends no groups when the list is empty', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('app.shopping-list'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('list.openCount', 0)
            ->where('list.crossedOffCount', 0)
            ->where('list.groups', []));
});

it('shows no price for a product no shop sells now', function (): void {
    $user = User::factory()->create();
    shoppingPageProduct($user, 'Sold out', 'ah.nl', '7.77')->shops()->update(['current_in_stock' => false]);

    $this->actingAs($user)
        ->get(route('app.shopping-list'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('list.groups.0.shop', null)
            ->where('list.groups.0.skipped', false)
            ->where('list.groups.0.items.0.title', 'Sold out')
            ->where('list.groups.0.items.0.price', null));
});

it('shows the deal and the price per unit of what is still to buy, not of what is crossed off', function (): void {
    $user = User::factory()->create();
    $product = shoppingPageProduct($user, 'Coffee');
    $product->shops()->update(['current_price' => '2.00', 'single_item_price' => '2.85', 'bundle_quantity' => 2, 'bundle_total_price' => '4.00', 'pack_quantity' => '500', 'pack_unit' => 'g']);
    $product->refresh()->recomputeCheapestShop();

    $this->actingAs($user)
        ->get(route('app.shopping-list'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('list.groups.0.items.0.pack', fn (mixed $pack): bool => is_string($pack) && str_contains($pack, '/kg'))
            ->where('list.groups.0.items.0.deal', '2 for €4.00 · or €2.85 each'));

    $product->setCrossedOff(crossedOff: true);

    $this->get(route('app.shopping-list'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('list.groups.0.items.0.pack', null)
        ->where('list.groups.0.items.0.deal', null));
});

it('crosses an item off and back', function (): void {
    $user = User::factory()->create();
    $product = shoppingPageProduct($user, 'Coffee');
    $this->actingAs($user);

    $this->patch(route('app.shopping-list.items.update', $product), ['crossed_off' => true])->assertRedirect();

    expect($product->refresh()->isCrossedOff())->toBeTrue();
    $this->get(route('app.shopping-list'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('list.crossedOffCount', 1)
        ->where('list.groups.0.items.0.crossedOff', true));

    $this->patch(route('app.shopping-list.items.update', $product), ['crossed_off' => false])->assertRedirect();

    expect($product->refresh()->isCrossedOff())->toBeFalse()
        ->and($product->isOnShoppingList())->toBeTrue();
    $this->get(route('app.shopping-list'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('list.crossedOffCount', 0));
});

it('keeps an item crossed off when two tabs cross it off', function (): void {
    $user = User::factory()->create();
    $product = shoppingPageProduct($user, 'Coffee');
    $this->actingAs($user);

    $this->patch(route('app.shopping-list.items.update', $product), ['crossed_off' => true])->assertRedirect();
    $this->patch(route('app.shopping-list.items.update', $product), ['crossed_off' => true])->assertRedirect();

    expect($product->refresh()->isCrossedOff())->toBeTrue();
});

it('removes an item from the list, and the product stays tracked', function (): void {
    $user = User::factory()->create();
    $product = shoppingPageProduct($user, 'Coffee');

    $this->actingAs($user)->delete(route('app.shopping-list.items.destroy', $product))->assertRedirect();

    expect($product->refresh()->isOnShoppingList())->toBeFalse()
        ->and(shoppingGroups($user))->toBeEmpty();
});

it('clears only the crossed-off items', function (): void {
    $user = User::factory()->create();
    $crossed = shoppingPageProduct($user, 'Bread');
    $crossed->setCrossedOff(crossedOff: true);
    $open = shoppingPageProduct($user, 'Butter');
    $theirs = shoppingPageProduct(User::factory()->create(), 'Theirs');
    $theirs->setCrossedOff(crossedOff: true);

    $this->actingAs($user)
        ->from(route('app.shopping-list', ['skip' => ['lidl.nl']]))
        ->delete(route('app.shopping-list.clear-crossed-off'))
        ->assertRedirect(route('app.shopping-list', ['skip' => ['lidl.nl']]))
        ->assertInertiaFlash('toast', ['variant' => 'info', 'text' => 'Cleared 1 item.']);

    expect($crossed->refresh()->isOnShoppingList())->toBeFalse()
        ->and($open->refresh()->isOnShoppingList())->toBeTrue()
        ->and($theirs->refresh()->isOnShoppingList())->toBeTrue()
        ->and(shoppingGroups($user))->toBe([['ah.nl', ['Butter']]]);
});

it('does nothing when clear is called with nothing crossed off', function (): void {
    $user = User::factory()->create();
    $open = shoppingPageProduct($user, 'Open');

    $this->actingAs($user)->delete(route('app.shopping-list.clear-crossed-off'))->assertRedirect();

    expect($open->refresh()->isOnShoppingList())->toBeTrue();
});

it('answers 404 for another account\'s product and changes nothing', function (string $method): void {
    $theirs = shoppingPageProduct(User::factory()->create(), 'Theirs');

    $this->actingAs(User::factory()->create())
        ->json($method, "/app/shopping-list/{$theirs->id}", ['crossed_off' => true])
        ->assertNotFound();

    expect($theirs->refresh()->isOnShoppingList())->toBeTrue()
        ->and($theirs->isCrossedOff())->toBeFalse();
})->with(['PATCH', 'DELETE']);

it('answers 404 for an id that is not a UUID', function (string $method): void {
    $this->actingAs(User::factory()->create())
        ->json($method, '/app/shopping-list/' . rawurlencode("1' OR 1=1"), ['crossed_off' => true])
        ->assertNotFound();
})->with(['PATCH', 'DELETE']);

it('renders the page in the same number of queries however long the list is', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);
    shoppingPageProduct($user, 'First');

    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('app.shopping-list'))->assertOk();

        return count(DB::getQueryLog());
    };

    $count();
    $one = $count();

    foreach (range(1, 12) as $i) {
        shoppingPageProduct($user, 'Product ' . $i, $i % 2 === 0 ? 'ah.nl' : 'lidl.nl');
    }

    expect($count())->toBe($one);
});

it('regroups the list when a shop is skipped', function (): void {
    $user = User::factory()->create();
    $coffee = shoppingPageProduct($user, 'Coffee', 'ah.nl', '1.00');
    Shop::factory()->for($coffee)->create(['url' => 'https://jumbo.com/p/coffee', 'current_price' => '1.50', 'currency' => 'EUR']);
    shoppingPageProduct($user, 'Milk', 'jumbo.com', '0.99');

    expect(shoppingGroups($user))->toBe([['ah.nl', ['Coffee']], ['jumbo.com', ['Milk']]])
        ->and(shoppingGroups($user, ['ah.nl']))->toBe([['jumbo.com', ['Coffee', 'Milk']]]);

    $this->get(route('app.shopping-list', ['skip' => ['ah.nl']]))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('skip', ['ah.nl'])
        ->where('list.shops.0.host', 'jumbo.com')
        ->where('list.shops.0.going', true)
        ->where('list.shops.1.host', 'ah.nl')
        ->where('list.shops.1.going', false)
        ->where('list.groups.0.items.0.price', '€1.50'));
});

it('names the skipped shop for a product no other shop sells', function (): void {
    $user = User::factory()->create();
    shoppingPageProduct($user, 'Tea', 'lidl.nl');

    $this->actingAs($user)
        ->get(route('app.shopping-list', ['skip' => ['lidl.nl']]))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('list.groups.0.skipped', true)
            ->where('list.groups.0.shop', null)
            ->where('list.groups.0.items.0.soldAt.host', 'lidl.nl')
            ->where('list.groups.0.items.0.soldAt.name', 'Lidl'));

    $this->get(route('app.shopping-list'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('list.groups.0.skipped', false)
        ->where('list.groups.0.items.0.soldAt', null));
});

it('counts on each shop button what is listed under that shop, not every item it sells', function (): void {
    $user = User::factory()->create();
    $coffee = shoppingPageProduct($user, 'Coffee', 'ah.nl', '1.00');
    Shop::factory()->for($coffee)->create(['url' => 'https://jumbo.com/p/coffee', 'current_price' => '1.50', 'currency' => 'EUR']);
    shoppingPageProduct($user, 'Milk', 'jumbo.com', '0.99');

    // jumbo.com sells both, but only Milk is listed under it.
    $this->actingAs($user)
        ->get(route('app.shopping-list'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('list.shops.0.host', 'jumbo.com')
            ->where('list.shops.0.toBuy', 1)
            ->where('list.shops.1.toBuy', 1));
});

it('keeps only hosts from a hand-edited address', function (mixed $skip, array $kept): void {
    $user = User::factory()->create();
    shoppingPageProduct($user, 'Tea', 'lidl.nl');

    $this->actingAs($user)
        ->get(route('app.shopping-list', ['skip' => $skip]))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('skip', $kept));
})->with([
    'nested' => [[['nested'], 'lidl.nl'], ['lidl.nl']],
    'twice' => [['lidl.nl', 'lidl.nl'], ['lidl.nl']],
    'empty' => [[''], []],
    'one value' => ['lidl.nl', ['lidl.nl']],
    'too long' => [[str_repeat('a', 300)], []],
]);

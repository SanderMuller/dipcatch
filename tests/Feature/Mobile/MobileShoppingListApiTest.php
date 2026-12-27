<?php declare(strict_types=1);

use App\Actions\ShoppingList\ApplyListChanges;
use App\Http\Requests\Mobile\ListChangesRequest;
use App\Models\AppliedListChange;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The shopping list of the DipCatch app, which sends the changes it kept while
 * it had no connection.
 */
beforeEach(function (): void {
    Cache::flush();
    Carbon::setTestNow('2026-12-26 10:15:30');
});

/**
 * A product for €2.00 at one shop, on the list since 10:15:30.
 *
 * @param  array<model-property<Product>, mixed>  $attributes
 */
function mobileListProduct(User $user, string $title, string $host = 'ah.nl', array $attributes = []): Product
{
    $product = Product::factory()->for($user)->listed()->create(['title' => $title, 'currency' => 'EUR', 'image_url' => null, ...$attributes]);
    Shop::factory()->for($product)->create([
        'url' => "https://{$host}/p/" . Str::slug($title),
        'currency' => 'EUR',
        'current_price' => '2.00',
        'pack_quantity' => '400.00',
        'pack_unit' => 'g',
    ]);
    $product->refresh()->recomputeCheapestShop();

    return $product->refresh();
}

/**
 * @return array{id: string, product_id: string, listed_at: ?string, action: string}
 */
function mobileListChange(Product|string $product, string $action, ?string $listedAt = '2026-12-26T10:15:30Z', string $id = 'change'): array
{
    return ['id' => $id, 'product_id' => $product instanceof Product ? (string) $product->id : $product, 'listed_at' => $listedAt, 'action' => $action];
}

test('the list is grouped by the shop to buy at, in the shape installed apps read', function (): void {
    $me = mobileUser();
    $coffee = mobileListProduct($me, 'Coffee', attributes: ['image_url' => 'https://cdn.example.com/coffee.jpg']);
    $tea = mobileListProduct($me, 'Tea');
    $tea->setCrossedOff(crossedOff: true);
    $gone = mobileListProduct($me, 'Sold out');
    $gone->shops()->update(['current_in_stock' => false]);
    Product::factory()->for($me)->create(['title' => 'Not listed']);
    mobileListProduct(User::factory()->create(), 'Not mine');

    $this->getJson('/api/mobile/v1/shopping-list')->assertOk()->assertExactJson([
        'open_count' => 2,
        'crossed_off_count' => 1,
        'groups' => [
            [
                'shop' => ['name' => 'Albert Heijn', 'host' => 'ah.nl'],
                'items' => [
                    [
                        'product_id' => $coffee->id,
                        'title' => 'Coffee',
                        'image_url' => 'https://cdn.example.com/coffee.jpg',
                        'price_text' => '€2.00',
                        'price_note' => '400 g · €5.00 /kg',
                        'crossed_off' => false,
                        'listed_at' => '2026-12-26T10:15:30Z',
                    ],
                    [
                        'product_id' => $tea->id,
                        'title' => 'Tea',
                        'image_url' => null,
                        'price_text' => '€2.00',
                        'price_note' => '400 g · €5.00 /kg',
                        'crossed_off' => true,
                        'listed_at' => '2026-12-26T10:15:30Z',
                    ],
                ],
            ],
            [
                'shop' => null,
                'items' => [[
                    'product_id' => $gone->id,
                    'title' => 'Sold out',
                    'image_url' => null,
                    'price_text' => null,
                    'price_note' => null,
                    'crossed_off' => false,
                    'listed_at' => '2026-12-26T10:15:30Z',
                ]],
            ],
        ],
    ]);
});

test('an empty list has no groups', function (): void {
    mobileUser();

    $this->getJson('/api/mobile/v1/shopping-list')
        ->assertOk()
        ->assertExactJson(['open_count' => 0, 'crossed_off_count' => 0, 'groups' => []]);
});

test('each action sets its state, once or twice, and leaves updated_at alone', function (string $action, bool $crossedOffBefore, bool $listed, bool $crossedOff): void {
    $product = mobileListProduct(mobileUser(), 'Coffee');
    $product->setCrossedOff($crossedOffBefore);
    $updatedAt = Product::query()->whereKey($product->id)->value('updated_at');
    $this->travel(5)->minutes();

    $this->postJson('/api/mobile/v1/shopping-list/changes', ['changes' => [mobileListChange($product, $action)]])
        ->assertOk()
        ->assertJsonPath('skipped', []);
    $this->postJson('/api/mobile/v1/shopping-list/changes', ['changes' => [mobileListChange($product, $action, id: 'another')]])->assertOk();

    $product->refresh();

    expect($product->isOnShoppingList())->toBe($listed)
        ->and($product->isCrossedOff())->toBe($crossedOff)
        ->and(Product::query()->whereKey($product->id)->value('updated_at'))->toEqual($updatedAt);
})->with([
    'cross off' => ['cross_off', false, true, true],
    'cross off what is crossed off' => ['cross_off', true, true, true],
    'uncross' => ['uncross', true, true, false],
    'remove' => ['remove', false, false, false],
    'add what is crossed off' => ['add', true, true, false],
]);

test('a repeated change is known after a cache flush, and twice in one request', function (): void {
    $product = mobileListProduct(mobileUser(), 'Coffee');
    $product->removeFromShoppingList();
    $add = mobileListChange($product, 'add', id: 'lost-answer');
    $this->postJson('/api/mobile/v1/shopping-list/changes', ['changes' => [$add, $add]])->assertOk()->assertJsonPath('skipped', []);
    $product->refresh()->removeFromShoppingList();
    Cache::flush();
    $this->travel(5)->months();

    $this->postJson('/api/mobile/v1/shopping-list/changes', ['changes' => [$add]])->assertOk();

    expect($product->refresh()->isOnShoppingList())->toBeFalse()
        ->and(AppliedListChange::query()->count())->toBe(1);

    $this->travel(2)->months();
    $this->artisan('model:prune', ['--model' => [AppliedListChange::class]])->assertSuccessful();
    expect(AppliedListChange::query()->count())->toBe(0);
});

test('a change the app sends again does not undo what happened on the website since', function (string $action, bool $crossedOffBefore, Closure $onWebsite, bool $listed, bool $crossedOff): void {
    $product = mobileListProduct(mobileUser(), 'Coffee');
    $product->setCrossedOff($crossedOffBefore);
    $change = ['changes' => [mobileListChange($product, $action, id: 'lost-answer')]];
    $this->postJson('/api/mobile/v1/shopping-list/changes', $change)->assertOk();
    $onWebsite($product->refresh());

    $this->postJson('/api/mobile/v1/shopping-list/changes', $change)->assertOk()->assertJsonPath('skipped', []);

    $product->refresh();
    expect($product->isOnShoppingList())->toBe($listed)->and($product->isCrossedOff())->toBe($crossedOff);
})->with([
    'added, then crossed off' => ['add', true, fn (Product $product) => $product->setCrossedOff(crossedOff: true), true, true],
    'added, then removed' => ['add', true, fn (Product $product) => $product->removeFromShoppingList(), false, false],
    'crossed off, then uncrossed' => ['cross_off', false, fn (Product $product) => $product->setCrossedOff(crossedOff: false), true, false],
    'uncrossed, then crossed off' => ['uncross', true, fn (Product $product) => $product->setCrossedOff(crossedOff: true), true, true],
]);

test('adding puts a product on the list, and leaves an open one where it was', function (): void {
    $me = mobileUser();
    $new = mobileListProduct($me, 'New', attributes: ['listed_at' => null]);
    $open = mobileListProduct($me, 'Open');
    $this->travel(1)->hours();

    $this->postJson('/api/mobile/v1/shopping-list/changes', ['changes' => [
        mobileListChange($new, 'add', listedAt: null),
        mobileListChange($open, 'add', listedAt: null),
    ]])->assertOk()->assertJsonPath('skipped', [])->assertJsonPath('open_count', 2);

    expect($new->refresh()->listed_at?->toIso8601ZuluString())->toBe('2026-12-26T11:15:30Z')
        ->and($open->refresh()->listed_at?->toIso8601ZuluString())->toBe('2026-12-26T10:15:30Z');
});

test('changes to one product apply in the order they were made', function (): void {
    $product = mobileListProduct(mobileUser(), 'Coffee');

    $this->postJson('/api/mobile/v1/shopping-list/changes', ['changes' => [
        mobileListChange($product, 'cross_off'),
        mobileListChange($product, 'uncross'),
        mobileListChange($product, 'cross_off'),
        mobileListChange($product, 'uncross'),
    ]])->assertOk()->assertJsonPath('open_count', 1)->assertJsonPath('crossed_off_count', 0);
});

test('an old change does not touch a product that was put back on the list later', function (string $action): void {
    $product = mobileListProduct(mobileUser(), 'Coffee');
    $product->removeFromShoppingList();
    $this->travel(1)->hours();
    $product->addToShoppingList();

    $this->postJson('/api/mobile/v1/shopping-list/changes', ['changes' => [mobileListChange($product, $action, id: 'old')]])
        ->assertOk()
        ->assertJsonPath('skipped', ['old'])
        ->assertJsonPath('open_count', 1);
})->with(['cross_off', 'remove']);

test('the time of an entry is compared as a moment, in whole seconds', function (string $listedAt): void {
    $product = mobileListProduct(mobileUser(), 'Coffee');

    $this->postJson('/api/mobile/v1/shopping-list/changes', ['changes' => [mobileListChange($product, 'cross_off', $listedAt)]])
        ->assertOk()
        ->assertJsonPath('skipped', [])
        ->assertJsonPath('crossed_off_count', 1);
})->with(['2026-12-26T11:15:30+01:00', '2026-12-26T10:15:30.412Z']);

test('a change that has nothing to apply to is skipped, and the others still apply', function (): void {
    $me = mobileUser();
    $coffee = mobileListProduct($me, 'Coffee');
    $unlisted = mobileListProduct($me, 'Unlisted', attributes: ['listed_at' => null]);
    $foreign = mobileListProduct(User::factory()->create(), 'Not mine');

    $this->postJson('/api/mobile/v1/shopping-list/changes', ['changes' => [
        mobileListChange((string) Str::uuid(), 'cross_off', id: 'gone'),
        mobileListChange($foreign, 'remove', id: 'foreign'),
        mobileListChange($foreign, 'add', id: 'foreign-add'),
        mobileListChange($unlisted, 'cross_off', id: 'unlisted'),
        mobileListChange($unlisted, 'cross_off', listedAt: null, id: 'no-time'),
        mobileListChange($coffee, 'cross_off', id: 'coffee'),
    ]])
        ->assertOk()
        ->assertJsonPath('skipped', ['gone', 'foreign', 'foreign-add', 'unlisted', 'no-time'])
        ->assertJsonPath('crossed_off_count', 1);

    expect($foreign->refresh()->isOnShoppingList())->toBeTrue()
        ->and($unlisted->refresh()->isOnShoppingList())->toBeFalse();
});

test('a request the app could never send is refused and changes nothing', function (Closure $changes): void {
    $product = mobileListProduct(mobileUser(), 'Coffee');

    $this->postJson('/api/mobile/v1/shopping-list/changes', ['changes' => $changes($product)])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid_input');

    expect($product->refresh()->isCrossedOff())->toBeFalse();
})->with([
    'more than the maximum' => [fn (Product $product): array => array_fill(0, ListChangesRequest::MAX_CHANGES + 1, mobileListChange($product, 'cross_off'))],
    'an unknown action' => [fn (Product $product): array => [mobileListChange($product, 'cross_off'), mobileListChange($product, 'toggle')]],
    'a malformed product id' => [fn (Product $product): array => [mobileListChange($product, 'cross_off'), mobileListChange('nope', 'cross_off')]],
    'a malformed time' => [fn (Product $product): array => [mobileListChange($product, 'cross_off'), mobileListChange($product, 'cross_off', 'yesterday-ish')]],
    'no changes' => [fn (): array => []],
]);

test('the maximum number of changes is accepted', function (): void {
    $product = mobileListProduct(mobileUser(), 'Coffee');

    $this->postJson('/api/mobile/v1/shopping-list/changes', ['changes' => array_fill(0, ListChangesRequest::MAX_CHANGES, mobileListChange($product, 'cross_off'))])
        ->assertOk()
        ->assertJsonPath('crossed_off_count', 1);
});

test('reading the list takes as many queries for six products as for one', function (): void {
    $me = mobileUser();
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/mobile/v1/shopping-list')->assertOk();

        return count(DB::getQueryLog());
    };

    mobileListProduct($me, 'First');
    $count();
    $one = $count();

    foreach (range(1, 5) as $number) {
        mobileListProduct($me, "Product {$number}", "shop{$number}.example");
    }

    expect($count())->toBe($one);
});

test('only the newest applied changes of an account are remembered', function (): void {
    $me = mobileUser();
    $product = mobileListProduct($me, 'Coffee');
    $other = User::factory()->create();
    $rows = static fn (User $user, int $count): array => array_map(
        static fn (int $number): array => ['user_id' => $user->id, 'change_hash' => hash('sha256', "{$user->id}-{$number}"), 'applied_at' => now()],
        range(1, $count),
    );
    AppliedListChange::query()->insert([...$rows($other, 1), ...$rows($me, ApplyListChanges::REMEMBERED)]);
    $crossOff = ['changes' => [mobileListChange($product, 'cross_off', id: 'newest')]];

    $this->postJson('/api/mobile/v1/shopping-list/changes', $crossOff)->assertOk()->assertJsonPath('skipped', []);

    expect(AppliedListChange::query()->where('user_id', $me->id)->count())->toBe(ApplyListChanges::REMEMBERED)
        ->and(AppliedListChange::query()->where('change_hash', hash('sha256', "{$me->id}-1"))->exists())->toBeFalse()
        ->and(AppliedListChange::query()->where('user_id', $other->id)->count())->toBe(1);

    $product->refresh()->setCrossedOff(crossedOff: false);
    $this->postJson('/api/mobile/v1/shopping-list/changes', $crossOff)->assertOk();
    expect($product->refresh()->isCrossedOff())->toBeFalse();
});

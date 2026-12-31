<?php declare(strict_types=1);

use App\Enums\CategorySource;
use App\Enums\PriceDisplay;
use App\Enums\ProductCategory;
use App\Models\PriceDropEvent;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('lists only the signed-in users products', function (): void {
    $mine = User::factory()->create();
    Product::factory()->create(['user_id' => $mine->id, 'title' => 'My coffee']);
    Product::factory()->create(['title' => 'Somebody elses coffee']);

    $this->actingAs($mine);

    expect(listedTitles())->toBe(['My coffee']);
});

it('searches by title whether or not the accents are typed', function (string $search): void {
    $user = User::factory()->create();
    Product::factory()->create(['user_id' => $user->id, 'title' => 'Andrélon droogshampoo Verrassend Volume / Volume boost 250 ml']);
    Product::factory()->create(['user_id' => $user->id, 'title' => 'Dish soap']);

    $this->actingAs($user);

    expect(listedTitles(['q' => $search]))->toBe(['Andrélon droogshampoo Verrassend Volume / Volume boost 250 ml']);
})->with(['without the accent' => ['andrelon'], 'with the accent' => ['ANDRÉLON']]);

it('sorts by name, and ignores a sort key it does not offer', function (): void {
    $user = User::factory()->create();
    Product::factory()->create(['user_id' => $user->id, 'title' => 'Beta', 'created_at' => now()->subDay()]);
    Product::factory()->create(['user_id' => $user->id, 'title' => 'alpha', 'created_at' => now()]);

    $this->actingAs($user);

    // Lowercase first: Postgres orders capitals ahead of lowercase, so a bare
    // ORDER BY title would put "Beta" in front of "alpha".
    expect(listedTitles(['sort' => 'title']))->toBe(['alpha', 'Beta']);

    // `sort` arrives from the URL, so a key the dropdown does not offer must
    // not reach the query. It falls back to the default: neither dropped, so
    // the newest comes first.
    expect(productList(['sort' => 'user_id'])->inertiaProps('filters.sort'))->toBe('biggest_drop')
        ->and(listedTitles(['sort' => 'user_id']))->toBe(['alpha', 'Beta']);
});

it('draws the first page in the sort this browser last chose', function (): void {
    $user = User::factory()->create();
    Product::factory()->create(['user_id' => $user->id, 'title' => 'alpha', 'created_at' => now()->subDay()]);
    Product::factory()->create(['user_id' => $user->id, 'title' => 'Beta', 'created_at' => now()]);

    $this->actingAs($user);

    // Restoring the sort in the browser re-sorted the list after it drew.
    // The server reads it, so the first response is already in that order.
    $this->withCookie('products_sort', 'title');
    expect(listedTitles())->toBe(['alpha', 'Beta'])
        // A sort in the URL wins over the remembered one.
        ->and(listedTitles(['sort' => 'created_at']))->toBe(['Beta', 'alpha']);

    // A cookie holding a key the list does not offer is ignored.
    $this->withCookie('products_sort', 'user_id');
    expect(listedTitles())->toBe(['Beta', 'alpha']);
});

it('remembers a chosen sort for the next visit, and only a sort it offers', function (): void {
    $this->actingAs(User::factory()->create());

    // Only a sort the person picks: a link that carries one changes nothing.
    productList(['sort' => 'title'])->assertCookieMissing('products_sort');

    $this->withHeader('X-Remember-Sort', '1');
    productList(['sort' => 'user_id'])->assertCookieMissing('products_sort');
    productList(['sort' => 'title'])->assertCookie('products_sort', 'title');
});

it('sorts by the biggest drop by default, with products not in a drop last', function (): void {
    $user = User::factory()->create();
    $small = Product::factory()->create(['user_id' => $user->id, 'title' => 'Small drop', 'last_notified_price' => '9.50', 'last_notified_at' => now()]);
    $big = Product::factory()->create(['user_id' => $user->id, 'title' => 'Big drop', 'last_notified_price' => '6.00', 'last_notified_at' => now()]);
    Product::factory()->create(['user_id' => $user->id, 'title' => 'Never dropped']);

    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $small->id, 'drop_pct' => 5]);
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $big->id, 'drop_pct' => 40]);

    $this->actingAs($user);

    expect(productList()->inertiaProps('filters.sort'))->toBe('biggest_drop')
        ->and(listedTitles())->toBe(['Big drop', 'Small drop', '[drop]', 'Never dropped']);
});

it('draws a line between the products in a drop and the rest, only when sorted by drop', function (): void {
    $user = User::factory()->create();
    $dropped = Product::factory()->create(['user_id' => $user->id, 'title' => 'Big drop', 'last_notified_price' => '6.00', 'last_notified_at' => now()]);
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $dropped->id, 'drop_pct' => 40]);
    Product::factory()->create(['user_id' => $user->id, 'title' => 'Never dropped']);

    $this->actingAs($user);

    expect(productList()->inertiaProps('products.cards.1.divider'))->toBe(['key' => 'drop', 'label' => 'No discount right now'])
        ->and(listedTitles())->toBe(['Big drop', '[drop]', 'Never dropped'])
        ->and(listedTitles(['sort' => 'title']))->toBe(['Big drop', 'Never dropped']);
});

it('draws the line at the top of the next page when the drops fill the page before it', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 24) as $i) {
        $dropped = Product::factory()->create(['user_id' => $user->id, 'title' => 'Drop ' . $i, 'last_notified_price' => '6.00', 'last_notified_at' => now()]);
        PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $dropped->id, 'drop_pct' => 10 + $i]);
    }

    Product::factory()->create(['user_id' => $user->id, 'title' => 'Never dropped']);

    $this->actingAs($user);

    expect(listedTitles())->toHaveCount(24)->not->toContain('[drop]')
        ->and(listedTitles(['page' => 2]))->toBe(['[drop]', 'Never dropped'])
        ->and(productList(['page' => 2])->inertiaProps('products.pagination'))->toBe(['page' => 2, 'lastPage' => 2, 'from' => 25, 'to' => 25, 'total' => 25]);
});

it('puts the products at their alert price first, then the ones on discount, then the rest, each under its line', function (): void {
    $user = User::factory()->create();
    productWithCheapestShop($user, 'Plain product', []);
    // A deal at a shop, with no drop alert of its own.
    productWithCheapestShop($user, 'Deal only', ['promotion_ends_at' => now()->addDays(3)]);
    productWithPackTarget($user, 'Under the alert', '2.50');
    // A target it has not reached: no different from a plain product.
    productWithPackTarget($user, 'Above the alert', '1.50');

    $this->actingAs($user);

    $titles = listedTitles();

    expect(array_slice($titles, 0, 5))->toBe(['[at-alert]', 'Under the alert', '[discount]', 'Deal only', '[drop]'])
        ->and(array_slice($titles, 5))->toEqualCanonicalizing(['Plain product', 'Above the alert'])
        ->and(array_filter(array_column(array_column(rowsOf(productList()->inertiaProps('products.cards')), 'divider'), 'label')))
        ->toBe(['At your alert price', 'On discount now', 'No discount right now']);
});

it('draws no discount line when nothing is on discount', function (): void {
    $user = User::factory()->create();
    productWithCheapestShop($user, 'Plain product', []);
    productWithPackTarget($user, 'Under the alert', '2.50');

    $this->actingAs($user);

    expect(listedTitles())->toBe(['[at-alert]', 'Under the alert', '[drop]', 'Plain product']);
});

it('counts a deal at the best-value shop as a discount', function (): void {
    $user = User::factory()->create();
    $product = productWithCheapestShop($user, 'Deal at the best value', []);
    $bestValue = Shop::factory()->for($product)->create(['url' => 'https://bulk.example/p/1', 'current_price' => '3.00', 'promotion_ends_at' => now()->addDays(3)]);
    $product->forceFill(['best_value_shop_id' => (string) $bestValue->id])->save();
    productWithCheapestShop($user, 'Plain product', []);

    $this->actingAs($user);

    expect(listedTitles())->toBe(['Deal at the best value', '[drop]', 'Plain product']);
});

it('groups only when sorted by drop', function (): void {
    $user = User::factory()->create();
    productWithPackTarget($user, 'Zest', '2.50');
    productWithCheapestShop($user, 'Apple', []);

    $this->actingAs($user);

    expect(listedTitles(['sort' => 'title']))->toBe(['Apple', 'Zest']);
});

it('counts a per-kilo alert, and leaves a paused product out of the alert group', function (): void {
    $user = User::factory()->create();
    productWithCheapestShop($user, 'Plain product', []);
    // €2.00 for 500 g is €4.00 a kilo, under a €4.50 target.
    productWithCheapestShop($user, 'Under the kilo alert', [], ['unit_price_target' => '4.50', 'best_value_price' => '2.00', 'best_value_pack_quantity' => '500.00', 'best_value_pack_unit' => 'g']);
    productWithPackTarget($user, 'Paused under the alert', '2.50', ['active' => false]);

    $this->actingAs($user);

    $titles = listedTitles();

    expect(array_slice($titles, 0, 3))->toBe(['[at-alert]', 'Under the kilo alert', '[drop]'])
        ->and(array_slice($titles, 3))->toContain('Paused under the alert');
});

it('counts a deal at the chosen shop as a discount, also when another shop is cheaper', function (): void {
    $user = User::factory()->create();
    $product = productWithCheapestShop($user, 'Deal at AH', ['host' => 'dirk.nl', 'url' => 'https://www.dirk.nl/p/1']);
    Shop::factory()->for($product)->create(['host' => 'ah.nl', 'url' => 'https://www.ah.nl/p/1', 'current_price' => '2.50', 'promotion_ends_at' => now()->addDays(3)]);
    productWithCheapestShop($user, 'Plain at AH', ['host' => 'ah.nl', 'url' => 'https://www.ah.nl/p/2']);

    $this->actingAs($user);

    expect(listedTitles(['shop' => 'ah.nl']))->toBe(['Deal at AH', '[drop]', 'Plain at AH']);
});

it('draws no line above a single group of products at their alert price', function (): void {
    $user = User::factory()->create();
    productWithPackTarget($user, 'Under the alert', '2.50');

    $this->actingAs($user);

    expect(listedTitles())->toBe(['Under the alert']);
});

it('draws no line when no product is in a drop', function (): void {
    $user = User::factory()->create();
    Product::factory()->count(2)->create(['user_id' => $user->id]);

    $this->actingAs($user);

    expect(listedTitles())->toHaveCount(2)->not->toContain('[drop]');
});

it('drops a product out of the drop sort once it is no longer in a drop', function (): void {
    $user = User::factory()->create();
    $inDrop = Product::factory()->create(['user_id' => $user->id, 'title' => 'Still down 10', 'last_notified_price' => '9.00', 'last_notified_at' => now()->subDays(2)]);
    // Dropped 60% once, from a shop since removed; the price is back and the
    // latch is clear.
    $recovered = Product::factory()->create(['user_id' => $user->id, 'title' => 'Recovered 60', 'last_notified_price' => null, 'created_at' => now()->subDays(5)]);

    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $inDrop->id, 'drop_pct' => 10]);
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $recovered->id, 'drop_pct' => 60]);

    $this->actingAs($user);

    expect(listedTitles())->toBe(['Still down 10', '[drop]', 'Recovered 60']);
});

it('ranks a product by its latest drop, not the biggest it ever had', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'title' => 'Down 8 now', 'last_notified_price' => '9.20', 'last_notified_at' => now()]);
    $other = Product::factory()->create(['user_id' => $user->id, 'title' => 'Down 20 now', 'last_notified_price' => '8.00', 'last_notified_at' => now()]);

    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $product->id, 'drop_pct' => 50, 'fired_at' => now()->subMonths(2)]);
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $product->id, 'drop_pct' => 8, 'fired_at' => now()]);
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $other->id, 'drop_pct' => 20, 'fired_at' => now()]);

    $this->actingAs($user);

    expect(listedTitles())->toBe(['Down 20 now', 'Down 8 now']);
});

it('sorts by the lowest price, with products that have none last', function (): void {
    $user = User::factory()->create();
    Product::factory()->create(['user_id' => $user->id, 'title' => 'Dearer', 'cheapest_price' => '9.00']);
    Product::factory()->create(['user_id' => $user->id, 'title' => 'Cheaper', 'cheapest_price' => '2.00']);
    Product::factory()->create(['user_id' => $user->id, 'title' => 'No price yet', 'cheapest_price' => null]);

    $this->actingAs($user);

    expect(listedTitles(['sort' => 'cheapest_price']))->toBe(['Cheaper', 'Dearer', 'No price yet']);
});

it('offers the create action below the plan limit', function (): void {
    $this->actingAs(User::factory()->create());

    expect(productList()->inertiaProps('canAddProduct'))->toBeTrue();
});

it('states the limit instead of offering creation when the plan is full', function (): void {
    $user = User::factory()->create();
    Product::factory()->count(20)->create(['user_id' => $user->id]);

    $this->actingAs($user);

    expect(productList()->inertiaProps('canAddProduct'))->toBeFalse();
});

it('renders an empty state and a no-match state', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    expect(productList()->inertiaProps('products.emptyMessage'))->toBe('Nothing tracked yet.');

    Product::factory()->create(['user_id' => $user->id, 'title' => 'Coffee']);

    expect(productList()->inertiaProps('products.emptyMessage'))->toBeNull()
        ->and(productList(['q' => 'zzzz'])->inertiaProps('products.emptyMessage'))->toBe('No product matches that search.');
});

it('shows the cheapest price and each shop that sells it', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create([
        'user_id' => $user->id,
        'title' => 'Coffee',
        'currency' => 'EUR',
        'cheapest_price' => '12.49',
    ]);
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/producten/coffee', 'current_price' => '12.49']);
    Shop::factory()->for($product)->create(['url' => 'https://jumbo.com/producten/coffee', 'current_price' => '13.99']);

    $this->actingAs($user);

    $card = listedCard('Coffee');

    expect($card)->toHaveKey('price.text', '€12.49')
        ->and(data_get($card, 'shops.*.shop.host'))->toBe(['ah.nl', 'jumbo.com'])
        ->and(data_get($card, 'shops.*.price.text'))->toBe(['€12.49', '€13.99']);
});

it('discloses bundle quantity beside the effective price', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['currency' => 'EUR', 'cheapest_price' => '2.00']);
    // Per unit on purpose: this test is about the per-unit headline.
    $product->forceFill(['price_display' => PriceDisplay::Unit])->save();
    $shop = Shop::factory()->for($product)->create([
        'current_price' => '2.00',
        'single_item_price' => '2.85',
        'bundle_quantity' => 2,
        'bundle_total_price' => '4.00',
        'pack_quantity' => '1500',
        'pack_unit' => 'ml',
    ]);
    $product->forceFill(['cheapest_shop_id' => $shop->id])->save();

    $this->actingAs($user);

    expect(listedCard($product->title))
        ->toHaveKey('deal', '2 for €4.00 · or €2.85 each')
        ->toHaveKey('regularUnitPrice', '€1.90 /l');
});

it('links the price and best-value shops out to the page that sells the product', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'currency' => 'EUR']);
    $shop = Shop::factory()->create([
        'product_id' => $product->id,
        'url' => 'https://jumbo.com/p/fanta',
        'current_price' => '2.00',
        'currency' => 'EUR',
    ]);

    $product->update(['cheapest_shop_id' => $shop->id, 'cheapest_price' => '2.00']);

    $this->actingAs($user);

    expect(listedCard($product->title)['shops'][0]['shop'])
        ->toHaveKey('href', $shop->url)
        // The shop's own logo, so the row is recognisable before it is read.
        ->and(listedCard($product->title)['shops'][0]['shop']['favicon'])->toContain('favicons?domain=' . $shop->host);
});

it('filters by one category', function (): void {
    $user = User::factory()->create();
    Product::factory()->categorised(ProductCategory::CoffeeTea)->create(['user_id' => $user->id, 'title' => 'Aroma Rood']);
    Product::factory()->categorised(ProductCategory::PetFood)->create(['user_id' => $user->id, 'title' => 'Kitten kibble']);
    Product::factory()->create(['user_id' => $user->id, 'title' => 'Unsorted thing']);

    $this->actingAs($user);

    expect(listedTitles(['category' => 'food.coffee_tea']))->toBe(['Aroma Rood']);
});

it('filters by a whole department', function (): void {
    $user = User::factory()->create();
    Product::factory()->categorised(ProductCategory::CoffeeTea)->create(['user_id' => $user->id, 'title' => 'Aroma Rood']);
    Product::factory()->categorised(ProductCategory::Frozen)->create(['user_id' => $user->id, 'title' => 'Frozen peas']);
    Product::factory()->categorised(ProductCategory::PetFood)->create(['user_id' => $user->id, 'title' => 'Kitten kibble']);

    $this->actingAs($user);

    expect(listedTitles(['category' => 'food']))->toEqualCanonicalizing(['Aroma Rood', 'Frozen peas']);
});

it('reads a category it does not know as all', function (): void {
    $user = User::factory()->create();
    Product::factory()->categorised(ProductCategory::CoffeeTea)->create(['user_id' => $user->id, 'title' => 'Aroma Rood']);
    Product::factory()->create(['user_id' => $user->id, 'title' => 'Unsorted thing']);

    $this->actingAs($user);

    expect(listedTitles(['category' => 'nonsense']))->toEqualCanonicalizing(['Aroma Rood', 'Unsorted thing'])
        ->and(productList(['category' => 'nonsense'])->inertiaProps('filters.category'))->toBe('');
});

it('shows the empty no-match state when a department holds no products', function (): void {
    $user = User::factory()->create();
    Product::factory()->categorised(ProductCategory::CoffeeTea)->create(['user_id' => $user->id, 'title' => 'Aroma Rood']);

    $this->actingAs($user);

    expect(productList(['category' => 'pets'])->inertiaProps('products'))
        ->toHaveKey('cards', [])
        ->toHaveKey('emptyMessage', 'No product in that category.');
});

it('offers only the categories this account uses, grouped with an option for the whole department', function (): void {
    $user = User::factory()->create();
    Product::factory()->categorised(ProductCategory::CoffeeTea)->create(['user_id' => $user->id, 'title' => 'Aroma Rood']);
    Product::factory()->categorised(ProductCategory::PetFood)->create(['user_id' => $user->id, 'title' => 'Kitten kibble']);
    Product::factory()->create(['user_id' => $user->id, 'title' => 'Unsorted thing']);
    Product::factory()->categorised(ProductCategory::Cycling)->create(['title' => 'Somebody elses bike']);

    $this->actingAs($user);

    expect(productList()->inertiaProps('categoryGroups'))->toBe([
        ['value' => 'food', 'label' => 'Food & drinks', 'allLabel' => 'All food & drinks', 'categories' => [['value' => 'food.coffee_tea', 'label' => 'Coffee & tea']]],
        ['value' => 'pets', 'label' => 'Pets', 'allLabel' => 'All pets', 'categories' => [['value' => 'pets.pet_food', 'label' => 'Pet food']]],
    ])->and(listedCard('Aroma Rood'))->toHaveKey('category', 'Coffee & tea');
});

it('offers a filtered department with only its used categories, or none when it has no products', function (): void {
    $user = User::factory()->create();
    Product::factory()->categorised(ProductCategory::CoffeeTea)->create(['user_id' => $user->id, 'title' => 'Aroma Rood']);

    $this->actingAs($user);

    expect(data_get(productList(['category' => 'food'])->inertiaProps('categoryGroups'), '*.categories.*.value'))->toBe(['food.coffee_tea']);

    $pets = productList(['category' => 'pets']);

    expect(array_column(rowsOf($pets->inertiaProps('categoryGroups')), 'categories', 'allLabel'))->toHaveKey('All pets', [])
        ->and($pets->inertiaProps('products.emptyMessage'))->toBe('No product in that category.');
});

it('keeps the current filter offered after its last product lost that category', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->categorised(ProductCategory::CoffeeTea)->create(['user_id' => $user->id, 'title' => 'Aroma Rood']);

    $this->actingAs($user);

    expect(listedTitles(['category' => 'food.coffee_tea']))->toBe(['Aroma Rood']);

    $product->forceFill(['category' => null, 'category_set_by' => CategorySource::User])->save();

    $list = productList(['category' => 'food.coffee_tea']);

    expect(data_get($list->inertiaProps('categoryGroups'), '*.categories.*.value'))->toBe(['food.coffee_tea'])
        ->and($list->inertiaProps('products.emptyMessage'))->toBe('No product in that category.');
});

it('shows how far a product in a drop sits below the price it alerted from', function (): void {
    $user = User::factory()->create();
    // Alerted at 7.99 (−20%), climbed back to 8.99 since: still latched, now −10%.
    $dropped = Product::factory()->create(['user_id' => $user->id, 'title' => 'Dropped coffee', 'cheapest_price' => '8.99', 'last_notified_price' => '7.99', 'last_notified_at' => now()]);
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $dropped->id, 'reference_price' => '9.99', 'new_price' => '7.99', 'drop_pct' => 20.0, 'currency' => 'EUR']);
    $recovered = Product::factory()->create(['user_id' => $user->id, 'title' => 'Recovered tea', 'last_notified_price' => null]);
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $recovered->id, 'drop_pct' => 35.0]);

    $this->actingAs($user);

    expect(listedCard('Dropped coffee')['price'])
        ->toHaveKey('drop.percent', 10)
        ->toHaveKey('was.title', 'Was €9.99')
        ->and(listedCard('Recovered tea'))->toHaveKey('price.drop', null);
});

it('marks a paused product as paused, with its price as the last one read', function (): void {
    $user = User::factory()->create();
    Product::factory()->create(['user_id' => $user->id, 'title' => 'Paused soap', 'active' => false, 'cheapest_price' => '4.79']);
    Product::factory()->create(['user_id' => $user->id, 'title' => 'Active tea', 'active' => true]);

    $this->actingAs($user);

    // "Last price read" stands over the price of an inactive one.
    expect(listedCard('Paused soap'))
        ->toHaveKey('active', false)
        ->toHaveKey('price.active', false)
        ->toHaveKey('price.text', '€4.79')
        ->and(listedCard('Active tea'))->toHaveKey('active', true)->toHaveKey('price.active', true);
});

it('states a per-unit drop in its unit, not beside a pack price it was not measured on', function (): void {
    $user = User::factory()->create();
    // The reference is a 500 g pack at €6.25, so €12.50 a kilo; the card's price is a 200 g pack.
    $product = Product::factory()->create(['user_id' => $user->id, 'title' => 'Crisps', 'cheapest_price' => '1.69', 'last_notified_price' => '1.69', 'last_notified_at' => now()]);
    Shop::factory()->for($product)->create(['current_price' => '1.69', 'pack_quantity' => '200.00', 'pack_unit' => 'g']);
    PriceDropEvent::factory()->create([
        'user_id' => $user->id,
        'product_id' => $product->id,
        'reference_price' => '6.25',
        'reference_unit_price' => '12.5000',
        'comparison_unit' => 'g',
        'new_price' => '1.69',
        'drop_pct' => 20.0,
        'currency' => 'EUR',
    ]);

    $this->actingAs($user);

    // A pack headline now: the per-unit drop states its old figure beside
    // the price per kilo, never as a struck pack price.
    expect(listedCard('Crisps'))
        ->toHaveKey('price.text', '€1.69')
        ->toHaveKey('price.was', null)
        ->toHaveKey('unitLine', '200 g · €8.45 /kg · was €12.50 /kg')
        ->and(propsText(productList()))->not->toContain('€6.25');
});

it('shows no drop for a pack-price alert on a product that now compares per unit', function (): void {
    $user = User::factory()->create();
    // Alerted on the pack price before the product had a pack size; now it
    // leads per kilo, and "Was €2.19" beside "€8.45 /kg" would compare two things.
    $product = Product::factory()->create(['user_id' => $user->id, 'title' => 'Crisps', 'cheapest_price' => '1.69', 'last_notified_price' => '1.69', 'last_notified_at' => now()]);
    // Per unit on purpose: this test is about the per-unit headline.
    $product->forceFill(['price_display' => PriceDisplay::Unit])->save();
    Shop::factory()->for($product)->create(['current_price' => '1.69', 'pack_quantity' => '200.00', 'pack_unit' => 'g']);
    $product->forceFill(['best_value_price' => '1.69', 'best_value_pack_quantity' => '200.00', 'best_value_pack_unit' => 'g'])->save();
    PriceDropEvent::factory()->create([
        'user_id' => $user->id,
        'product_id' => $product->id,
        'reference_price' => '2.19',
        'comparison_unit' => null,
        'new_price' => '1.69',
        'drop_pct' => 22.8,
        'currency' => 'EUR',
    ]);

    $this->actingAs($user);

    expect(listedCard('Crisps'))
        ->toHaveKey('price.text', '€8.45 /kg')
        ->toHaveKey('price.drop', null)
        ->toHaveKey('price.was', null)
        ->and(listedTitles(['discounted' => 1]))->toBeEmpty();
});

it('leads the card with the best value and notes the lowest pack price', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'currency' => 'EUR', 'title' => 'Tablets']);
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1', 'current_price' => '12.99', 'pack_quantity' => '400.00', 'pack_unit' => 'piece']);
    Shop::factory()->for($product)->create(['url' => 'https://kruidvat.nl/p/1', 'current_price' => '21.99', 'pack_quantity' => '800.00', 'pack_unit' => 'piece']);
    Shop::factory()->for($product)->create(['url' => 'https://etos.nl/p/1', 'current_price' => '26.99', 'pack_quantity' => '800.00', 'pack_unit' => 'piece']);
    Shop::factory()->for($product)->create(['url' => 'https://bol.com/p/1', 'current_price' => '13.49', 'pack_quantity' => '400.00', 'pack_unit' => 'piece']);
    $product->refresh()->recomputeCheapestShop();

    $this->actingAs($user);

    $card = listedCard('Tablets');

    // The winner is the first shop row even with four shops and a cheaper pack
    // two rows down; the rest follow by price per tablet.
    expect($card)
        ->toHaveKey('price.text', '€0.0275 /piece')
        ->toHaveKey('pack.text', '€21.99 for 800 pieces')
        ->toHaveKey('lowest.text', 'Lowest price €12.99 for 400 pieces at Albert Heijn')
        ->toHaveKey('moreShops', 1)
        ->and(data_get($card, 'shops.*.shop.name'))->toBe(['Kruidvat', 'Albert Heijn', 'bol.com'])
        ->and(data_get($card, 'shops.*.unitPrice'))->toBe(['€0.0275 /piece', '€0.0325 /piece', '€0.0337 /piece'])
        ->and(data_get($card, 'shops.*.price.text'))->toBe(['€21.99', '€12.99', '€13.49']);
});

it('lists the shop behind the card price first, even when an out-of-stock shop is lower', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'currency' => 'EUR']);
    Shop::factory()->for($product)->create(['url' => 'https://lidl.nl/p/coffee', 'current_price' => '9.99', 'current_in_stock' => false]);
    $best = Shop::factory()->for($product)->create(['url' => 'https://ah.nl/producten/coffee', 'current_price' => '12.49']);
    $product->forceFill(['cheapest_shop_id' => $best->id, 'cheapest_price' => '12.49'])->save();

    $this->actingAs($user);

    $shops = listedCard($product->title)['shops'];

    expect(data_get($shops, '*.shop.host'))->toBe(['ah.nl', 'lidl.nl'])
        ->and(data_get($shops, '*.price.text'))->toBe(['€12.49', '€9.99']);
});

it('shows only products with a discount when asked', function (): void {
    $user = User::factory()->create();

    $dropped = productWithCheapestShop($user, 'In a drop', [], ['last_notified_price' => '2.00', 'last_notified_at' => now()]);
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $dropped->id]);
    productWithCheapestShop($user, 'Promotion running', ['promotion_ends_at' => now()->addDays(3)]);
    productWithCheapestShop($user, 'Bundle read', ['current_price' => '2.00', 'single_item_price' => '2.85', 'bundle_quantity' => 2, 'bundle_total_price' => '4.00']);
    productWithCheapestShop($user, 'Promotion ended', ['promotion_ends_at' => now()->subDay()]);
    productWithCheapestShop($user, 'Promotion not started', ['promotion_starts_at' => now()->addDay(), 'promotion_ends_at' => now()->addDays(5)]);
    // A bundle stored beside a price that is not the bundle price is not the deal on offer.
    productWithCheapestShop($user, 'Bundle not read', ['current_price' => '2.85', 'single_item_price' => '2.85', 'bundle_quantity' => 2, 'bundle_total_price' => '4.00']);
    productWithCheapestShop($user, 'Full price', []);

    $this->actingAs($user);

    expect(listedTitles(['discounted' => 1]))->toEqualCanonicalizing(['In a drop', 'Promotion running', 'Bundle read'])
        ->and(listedTitles(['discounted' => 0]))->toContain('Full price');
});

it('counts a shop deal the same way the shop does', function (Closure $make, bool $counts): void {
    $user = User::factory()->create();
    $product = $make($user);
    $cheapest = $product instanceof Product ? $product->cheapestShop : null;

    // The SQL filter and the PHP rules must agree on every one of these.
    $php = $cheapest?->liveBundleOffer() !== null || $cheapest?->promotionWindow()?->isRunning() === true;
    expect($php)->toBe($counts);

    $this->actingAs($user);

    expect(listedTitles(['discounted' => 1]))->toBe($counts ? ['Checked'] : []);
})->with([
    'bundle that rounds' => [fn (User $user): Product => productWithCheapestShop($user, 'Checked', ['current_price' => '1.67', 'single_item_price' => '1.99', 'bundle_quantity' => 3, 'bundle_total_price' => '5.00']), true],
    'bundle with no single price stored' => [fn (User $user): Product => productWithCheapestShop($user, 'Checked', ['current_price' => '2.00', 'single_item_price' => null, 'bundle_quantity' => 2, 'bundle_total_price' => '4.00']), false],
    'bundle no cheaper than one' => [fn (User $user): Product => productWithCheapestShop($user, 'Checked', ['current_price' => '2.00', 'single_item_price' => '2.00', 'bundle_quantity' => 2, 'bundle_total_price' => '4.00']), false],
    'promotion that started' => [fn (User $user): Product => productWithCheapestShop($user, 'Checked', ['promotion_starts_at' => now()->subDay(), 'promotion_ends_at' => now()->addDay()]), true],
    'promotion that starts after it ends' => [fn (User $user): Product => productWithCheapestShop($user, 'Checked', ['promotion_starts_at' => now()->addDays(2), 'promotion_ends_at' => now()->addDay()]), false],
]);

it('ignores a deal at a shop that is not the cheapest', function (): void {
    $user = User::factory()->create();
    $product = productWithCheapestShop($user, 'Deal elsewhere', []);
    Shop::factory()->for($product)->create(['current_price' => '3.00', 'promotion_ends_at' => now()->addDays(3)]);

    $this->actingAs($user);

    expect(listedTitles(['discounted' => 1]))->toBeEmpty();
});

it('with a shop chosen, shows only the products on discount at that shop', function (): void {
    $user = User::factory()->create();
    $drop = ['last_notified_price' => '2.00', 'last_notified_at' => now()];

    $dealHere = productWithCheapestShop($user, 'Deal at ah', ['url' => 'https://jumbo.com/p/1', 'host' => 'jumbo.com']);
    Shop::factory()->for($dealHere)->create(['url' => 'https://ah.nl/p/1', 'current_price' => '3.00', 'promotion_ends_at' => now()->addDays(3)]);
    $dealThere = productWithCheapestShop($user, 'Deal at jumbo', ['url' => 'https://jumbo.com/p/2', 'host' => 'jumbo.com', 'promotion_ends_at' => now()->addDays(3)]);
    Shop::factory()->for($dealThere)->create(['url' => 'https://ah.nl/p/2', 'current_price' => '3.00']);
    $dropHere = productWithCheapestShop($user, 'Drop at ah', ['url' => 'https://ah.nl/p/3', 'host' => 'ah.nl'], $drop);
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $dropHere->id]);
    $dropThere = productWithCheapestShop($user, 'Drop at jumbo', ['url' => 'https://jumbo.com/p/4', 'host' => 'jumbo.com'], $drop);
    Shop::factory()->for($dropThere)->create(['url' => 'https://ah.nl/p/4', 'current_price' => '3.00']);
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $dropThere->id]);
    productWithCheapestShop($user, 'Full price at ah', ['url' => 'https://ah.nl/p/5', 'host' => 'ah.nl']);

    $this->actingAs($user);

    expect(listedTitles(['shop' => 'ah.nl', 'discounted' => 1]))->toEqualCanonicalizing(['Deal at ah', 'Drop at ah'])
        // Without a shop, a deal or drop at any shop the card leads with counts.
        ->and(listedTitles(['discounted' => 1]))->toContain('Deal at jumbo', 'Drop at jumbo');
});

it('says so when no product has a discount', function (): void {
    $user = User::factory()->create();
    Product::factory()->create(['user_id' => $user->id, 'title' => 'Full price']);

    $this->actingAs($user);

    expect(productList(['discounted' => 1])->inertiaProps('products.emptyMessage'))->toBe('No product has a discount right now.')
        // With another filter on, the message names the filter, not the whole list.
        ->and(productList(['discounted' => 1, 'status' => 'paused'])->inertiaProps('products.emptyMessage'))->toBe('No product in this filter has a discount right now.');
});

it('names the filter, not only the category, when more than one filter finds nothing', function (): void {
    $user = User::factory()->create();
    Product::factory()->categorised(ProductCategory::CoffeeTea)->create(['user_id' => $user->id, 'active' => true]);

    $this->actingAs($user);

    expect(productList(['category' => 'food', 'status' => 'paused'])->inertiaProps('products.emptyMessage'))->toBe('No product matches this filter.');
});

/**
 * A product whose cheapest shop carries the given columns.
 *
 * @param  array<model-property<Shop>, mixed>  $shop
 * @param  array<model-property<Product>, mixed>  $product
 */
function productWithCheapestShop(User $user, string $title, array $shop, array $product = []): Product
{
    $made = Product::factory()->create(['user_id' => $user->id, 'title' => $title]);
    $cheapest = Shop::factory()->for($made)->create(['current_price' => '2.00']);
    $cheapest->forceFill($shop)->save();
    $made->forceFill(['cheapest_shop_id' => $cheapest->id, 'cheapest_price' => $cheapest->current_price, ...$product])->save();

    return $made;
}

/**
 * A product whose cheapest shop sells it at €2.00, with a price for that
 * shop's pack as its alert.
 *
 * @param  array<model-property<Product>, mixed>  $product
 */
function productWithPackTarget(User $user, string $title, string $target, array $product = []): Product
{
    $made = productWithCheapestShop($user, $title, [], $product);
    $made->forceFill([
        'unit_price_target' => $target,
        'unit_price_target_unit' => 'pack',
        'unit_price_target_shop_id' => $made->cheapest_shop_id,
    ])->save();

    return $made;
}

it('shows no drop for a product whose price is back at the alert reference', function (): void {
    $user = User::factory()->create();
    // Alerted from 11.95, and the price is back at 11.95: still latched, but 0% down.
    $product = Product::factory()->create(['user_id' => $user->id, 'title' => 'Back at reference', 'cheapest_price' => '11.95', 'last_notified_price' => '10.00', 'last_notified_at' => now()]);
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $product->id, 'reference_price' => '11.95', 'new_price' => '10.00', 'drop_pct' => 16.3, 'currency' => 'EUR']);

    $this->actingAs($user);

    expect(listedCard('Back at reference'))->toHaveKey('price.drop', null);
});

it('sorts a product back at its alert reference with the ones not in a drop', function (): void {
    $user = User::factory()->create();
    // Alerted from 11.95 at 16%, and back at 11.95: latched, but 0% down now.
    $back = Product::factory()->create(['user_id' => $user->id, 'title' => 'Back at reference', 'cheapest_price' => '11.95', 'last_notified_price' => '10.00', 'last_notified_at' => now()]);
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $back->id, 'reference_price' => '11.95', 'new_price' => '10.00', 'drop_pct' => 16.3, 'currency' => 'EUR']);
    $down = Product::factory()->create(['user_id' => $user->id, 'title' => 'Down 5 now', 'cheapest_price' => '9.50', 'last_notified_price' => '9.50', 'last_notified_at' => now(), 'created_at' => now()->subDay()]);
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $down->id, 'reference_price' => '10.00', 'new_price' => '9.50', 'drop_pct' => 5, 'currency' => 'EUR']);

    $this->actingAs($user);

    expect(listedTitles())->toBe(['Down 5 now', '[drop]', 'Back at reference']);
});

it('never lists a sold-out shop ahead of one that can be bought from', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'currency' => 'EUR', 'title' => 'Tablets']);
    Shop::factory()->for($product)->create(['url' => 'https://kruidvat.nl/p/1', 'current_price' => '21.99', 'pack_quantity' => '800.00', 'pack_unit' => 'piece']);
    Shop::factory()->for($product)->create(['url' => 'https://etos.nl/p/1', 'current_price' => '9.99', 'pack_quantity' => '800.00', 'pack_unit' => 'piece', 'current_in_stock' => false]);
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1', 'current_price' => '12.99', 'pack_quantity' => '400.00', 'pack_unit' => 'piece']);
    $product->refresh()->recomputeCheapestShop();

    $this->actingAs($user);

    $shops = listedCard('Tablets')['shops'];

    // Etos is cheapest per tablet but sold out: it follows the live shops, on
    // its pack price, with no figure per tablet.
    expect(data_get($shops, '*.shop.name'))->toBe(['Kruidvat', 'Albert Heijn', 'Etos'])
        ->and(data_get($shops, '*.unitPrice'))->toBe(['€0.0275 /piece', '€0.0325 /piece', null])
        ->and($shops[2]['price']['text'])->toBe('€9.99');
});

it('leaves a drop the price has climbed back out of off "Only discounts"', function (): void {
    $user = User::factory()->create();
    // Latched, but the price is back at the reference: nothing to show, so not a discount.
    $back = Product::factory()->create(['user_id' => $user->id, 'title' => 'Back at reference', 'cheapest_price' => '11.95', 'last_notified_price' => '10.00', 'last_notified_at' => now()]);
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $back->id, 'reference_price' => '11.95', 'new_price' => '10.00', 'drop_pct' => 16.3, 'currency' => 'EUR']);
    // A per-unit alert whose best value is back above the reference per kilo.
    $unitBack = Product::factory()->create(['user_id' => $user->id, 'title' => 'Back per kilo', 'cheapest_price' => '2.20', 'best_value_price' => '2.20', 'best_value_pack_quantity' => '200.00', 'best_value_pack_unit' => 'g', 'last_notified_price' => '10.00', 'last_notified_at' => now()]);
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $unitBack->id, 'reference_price' => null, 'reference_unit_price' => '10.9500', 'new_unit_price' => '10.0000', 'comparison_unit' => 'g', 'new_price' => '2.00', 'drop_pct' => 8.7, 'currency' => 'EUR']);
    // Still down per kilo: 8.45 against 10.95.
    $unitDown = Product::factory()->create(['user_id' => $user->id, 'title' => 'Down per kilo', 'cheapest_price' => '1.69', 'best_value_price' => '1.69', 'best_value_pack_quantity' => '200.00', 'best_value_pack_unit' => 'g', 'last_notified_price' => '8.45', 'last_notified_at' => now()]);
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $unitDown->id, 'reference_price' => null, 'reference_unit_price' => '10.9500', 'new_unit_price' => '8.4500', 'comparison_unit' => 'g', 'new_price' => '1.69', 'drop_pct' => 22.8, 'currency' => 'EUR']);

    $this->actingAs($user);

    expect(listedTitles(['discounted' => 1]))->toBe(['Down per kilo']);
});

it('states a promotion the card is listed under "Only discounts" for', function (): void {
    $user = User::factory()->create();
    $product = productWithCheapestShop($user, 'Remia Friteslijn', ['host' => 'ah.nl', 'current_price' => '1.69', 'promotion_label' => '25% korting', 'promotion_ends_at' => now()->addDays(4)], ['last_notified_price' => '1.69', 'last_notified_at' => now()]);
    // In a drop, so it shows as a card: "Recently added" lists no prices.
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $product->id, 'reference_price' => '2.25', 'new_price' => '1.69', 'drop_pct' => 24.9, 'currency' => 'EUR']);

    $this->actingAs($user);

    expect(listedCard('Remia Friteslijn', ['discounted' => 1])['deal'])->toStartWith('25% korting until');
});

it('names the deal of the lowest-price shop in its note', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'currency' => 'EUR', 'title' => 'Crisps']);
    Shop::factory()->for($product)->create(['url' => 'https://lidl.nl/p/1', 'current_price' => '1.99', 'pack_quantity' => '370.00', 'pack_unit' => 'g']);
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1', 'current_price' => '1.69', 'pack_quantity' => '200.00', 'pack_unit' => 'g', 'promotion_label' => 'Bonus', 'promotion_ends_at' => now()->addDays(4)]);
    $product->refresh()->recomputeCheapestShop();

    $this->actingAs($user);

    expect(listedCard('Crisps', ['discounted' => 1]))
        ->toHaveKey('lowest.text', 'Lowest price €1.69 for 200 g at Albert Heijn')
        ->toHaveKey('deal', null)
        ->and(listedCard('Crisps', ['discounted' => 1])['lowest']['deal'])->toStartWith('Bonus until');
});

it('lists the cards without a query per card, and without their hover panels', function (): void {
    $queriesFor = function (int $count): int {
        $user = User::factory()->create();

        foreach (range(1, $count) as $index) {
            $product = Product::factory()->create(['user_id' => $user->id, 'currency' => 'EUR', 'title' => "Crisps {$index}"]);
            Shop::factory()->for($product)->create(['url' => "https://ah.nl/p/{$index}", 'current_price' => '1.69', 'pack_quantity' => '200.00', 'pack_unit' => 'g', 'promotion_ends_at' => now()->addDays(3)]);
            Shop::factory()->for($product)->create(['url' => "https://lidl.nl/p/{$index}", 'current_price' => '1.99', 'pack_quantity' => '370.00', 'pack_unit' => 'g']);
            $product->refresh()->recomputeCheapestShop();
        }

        $this->actingAs($user);
        app()->forgetScopedInstances();
        DB::flushQueryLog();
        DB::enableQueryLog();
        expect(listedTitles())->toHaveCount($count);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    expect($queriesFor(4))->toBe($queriesFor(1));
});

it('lists a drop from half a percent, as the badge rounds it', function (): void {
    $user = User::factory()->create();
    // 1 off 200 is 0.5%: the badge reads −1%. 1 off 250 is 0.4%: no badge.
    foreach ([['Half a percent', '199.00', '200.00'], ['Under half', '249.00', '250.00']] as [$title, $now, $was]) {
        $product = Product::factory()->create(['user_id' => $user->id, 'title' => $title, 'cheapest_price' => $now, 'last_notified_price' => $now, 'last_notified_at' => now()]);
        PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $product->id, 'reference_price' => $was, 'new_price' => $now, 'drop_pct' => 1.0, 'currency' => 'EUR']);
    }

    $this->actingAs($user);

    expect(listedTitles(['discounted' => 1]))->toBe(['Half a percent'])
        ->and(listedCard('Half a percent'))->toHaveKey('price.drop.percent', 1);
});

it('lists a deal at the best-value shop, which the card leads with', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'currency' => 'EUR', 'title' => 'Crisps']);
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1', 'current_price' => '1.69', 'pack_quantity' => '200.00', 'pack_unit' => 'g']);
    Shop::factory()->for($product)->create(['url' => 'https://lidl.nl/p/1', 'current_price' => '1.99', 'pack_quantity' => '370.00', 'pack_unit' => 'g', 'promotion_label' => 'Actie', 'promotion_ends_at' => now()->addDays(3)]);
    $product->refresh()->recomputeCheapestShop();

    $this->actingAs($user);

    expect(listedCard('Crisps', ['discounted' => 1])['deal'])->toStartWith('Actie until');
});

it('states a bundle as today\'s deal without a promotion window that has ended', function (): void {
    $user = User::factory()->create();
    productWithCheapestShop($user, 'Fanta', [
        'host' => 'jumbo.com', 'current_price' => '2.00', 'single_item_price' => '2.85', 'bundle_quantity' => 2, 'bundle_total_price' => '4.00',
        'promotion_label' => '2 voor 4,00', 'promotion_ends_at' => now()->subDay(),
    ]);

    $this->actingAs($user);

    expect(listedCard('Fanta', ['discounted' => 1]))->toHaveKey('deal', '2 for €4.00 · or €2.85 each');
});

it('states a running promotion on a dashboard card too', function (): void {
    $user = User::factory()->create();
    $product = productWithCheapestShop($user, 'Remia Friteslijn', ['host' => 'ah.nl', 'current_price' => '1.69', 'promotion_label' => '25% korting', 'promotion_ends_at' => now()->addDays(4)], ['last_notified_price' => '1.69', 'last_notified_at' => now()]);
    // In a drop, so it shows as a card: "Recently added" lists no prices.
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $product->id, 'reference_price' => '2.25', 'new_price' => '1.69', 'drop_pct' => 24.9, 'currency' => 'EUR']);

    $this->actingAs($user);

    $card = dashboardProp('overview.drops.0');

    expect($card['deal'])->toStartWith('25% korting until')
        // The deadline shows once: not again in a deal box or beside the shop.
        ->and($card['bestShop'])->toHaveKey('deal', null)->toHaveKey('deadline', null);
});

it('keeps an announced deal on a dashboard card', function (): void {
    $user = User::factory()->create();
    $product = productWithCheapestShop($user, 'Remia Friteslijn', ['host' => 'ah.nl', 'current_price' => '1.69', 'promotion_label' => '25% korting', 'promotion_starts_at' => now()->addDays(2), 'promotion_ends_at' => now()->addDays(8)], ['last_notified_price' => '1.69', 'last_notified_at' => now()]);
    // In a drop, so it shows as a card: "Recently added" lists no prices.
    PriceDropEvent::factory()->create(['user_id' => $user->id, 'product_id' => $product->id, 'reference_price' => '2.25', 'new_price' => '1.69', 'drop_pct' => 24.9, 'currency' => 'EUR']);

    $this->actingAs($user);

    expect(dashboardProp('overview.drops.0.bestShop.deal.upcoming'))
        ->toHaveKey('terms', '25% korting');
});

it('with a shop chosen, shows only the products that shop is the best buy for', function (): void {
    $user = User::factory()->create();
    $make = function (string $title, string $cheapHost, string $dearHost) use ($user): void {
        $product = Product::factory()->for($user)->create(['title' => $title, 'currency' => 'EUR']);
        $cheap = Shop::factory()->for($product)->create(['url' => "https://{$cheapHost}/p/1", 'current_price' => '1.00', 'currency' => 'EUR']);
        Shop::factory()->for($product)->create(['url' => "https://{$dearHost}/p/1", 'current_price' => '2.00', 'currency' => 'EUR']);
        // A good price there: €1.30 for 40 days before today's €1.00.
        priceHistory($cheap, '1.30');
        $product->refresh()->recomputeCheapestShop();
    };
    $make('Cheapest at ah', 'ah.nl', 'jumbo.com');
    $make('Cheapest at jumbo', 'jumbo.com', 'ah.nl');

    $this->actingAs($user);

    expect(listedTitles(['shop' => 'ah.nl']))->toEqualCanonicalizing(['Cheapest at ah', 'Cheapest at jumbo'])
        ->and(listedTitles(['shop' => 'ah.nl', 'bestBuy' => 1]))->toBe(['Cheapest at ah'])
        // Without a shop the filter has nothing to compare against, so it is off.
        ->and(productList(['bestBuy' => 1])->inertiaProps('filters.bestBuy'))->toBeFalse()
        ->and(listedTitles(['bestBuy' => 1]))->toContain('Cheapest at jumbo');
});

it('names the best-buy filter when it alone empties the list, and the whole filter otherwise', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['title' => 'Coffee', 'currency' => 'EUR']);
    Shop::factory()->for($product)->create(['url' => 'https://jumbo.com/p/1', 'current_price' => '1.00', 'currency' => 'EUR']);
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1', 'current_price' => '2.00', 'currency' => 'EUR']);
    $product->refresh()->recomputeCheapestShop();

    $this->actingAs($user);

    expect(productList(['shop' => 'ah.nl', 'bestBuy' => 1])->inertiaProps('products.emptyMessage'))->toBe('No product has its best buy at that shop right now.')
        ->and(productList(['shop' => 'ah.nl', 'bestBuy' => 1, 'q' => 'Coffee'])->inertiaProps('products.emptyMessage'))->toBe('No product matches this filter.');
});

it('shows only the products on the shopping list, crossed off or not', function (): void {
    $user = User::factory()->create();
    Product::factory()->listed()->create(['user_id' => $user->id, 'title' => 'Listed coffee']);
    Product::factory()->listedAndCrossedOff()->create(['user_id' => $user->id, 'title' => 'Bought tea']);
    Product::factory()->create(['user_id' => $user->id, 'title' => 'Dish soap']);

    $this->actingAs($user);

    expect(listedTitles(['onList' => 1]))->toEqualCanonicalizing(['Listed coffee', 'Bought tea']);
});

it('drops a product from the on-list filter once it comes off the list', function (): void {
    $user = User::factory()->create();
    $coffee = Product::factory()->listed()->create(['user_id' => $user->id, 'title' => 'Listed coffee']);

    $this->actingAs($user);

    expect(listedTitles(['onList' => 1]))->toBe(['Listed coffee']);

    $this->delete(route('app.shopping-list.items.destroy', $coffee));

    $list = productList(['onList' => 1]);

    expect($list->inertiaProps('products'))->toHaveKey('cards', [])->toHaveKey('emptyMessage', 'Nothing on your shopping list.')
        // Still there, so the filter that emptied the list can be turned off.
        ->and($list->inertiaProps('offersOnList'))->toBeTrue();
});

it('offers the on-list filter only to an account with something on its list', function (): void {
    $user = User::factory()->create();
    Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    expect(productList()->inertiaProps('offersOnList'))->toBeFalse();

    Product::factory()->listed()->create(['user_id' => $user->id]);

    expect(productList()->inertiaProps('offersOnList'))->toBeTrue();
});

it('marks a product whose price is at or under its target, and only that one', function (): void {
    $user = User::factory()->create();
    $reached = Product::factory()->withPackTarget('2.00', ['current_price' => '1.99'])->create(['user_id' => $user->id, 'title' => 'Reached']);
    $above = Product::factory()->withPackTarget('0.95', ['current_price' => '1.92'])->create(['user_id' => $user->id, 'title' => 'Above']);
    $perKilo = Product::factory()->create(['user_id' => $user->id, 'title' => 'Per kilo', 'unit_price_target' => '8.0000']);
    Shop::factory()->for($perKilo)->create(['current_price' => '4.99', 'pack_quantity' => '660.00', 'pack_unit' => 'g']);

    foreach ([$reached, $above, $perKilo] as $product) {
        $product->refresh()->recomputeCheapestShop();
    }

    $this->actingAs($user);

    // €4.99 for 660 g is €7.56 /kg, under the €8 target.
    expect(array_column(rowsOf(productList(['sort' => 'title'])->inertiaProps('products.cards')), 'atTarget', 'title'))
        ->toBe(['Above' => false, 'Per kilo' => true, 'Reached' => true]);
});

it('marks a price exactly at the target, but not a price above a per-unit target, nor a paused product', function (): void {
    $user = User::factory()->create();
    $exact = Product::factory()->withPackTarget('1.99', ['current_price' => '1.99'])->create(['user_id' => $user->id, 'title' => 'Exact']);
    $above = Product::factory()->create(['user_id' => $user->id, 'title' => 'Above per kilo', 'unit_price_target' => '7.0000', 'unit_price_target_unit' => 'g']);
    Shop::factory()->for($above)->create(['current_price' => '4.99', 'pack_quantity' => '660.00', 'pack_unit' => 'g']);
    $paused = Product::factory()->withPackTarget('2.00', ['current_price' => '1.50'])->create(['user_id' => $user->id, 'title' => 'Paused', 'active' => false]);

    foreach ([$exact, $above, $paused] as $product) {
        $product->refresh()->recomputeCheapestShop();
    }

    $this->actingAs($user);

    // €4.99 for 660 g is €7.56 /kg, above the €7 target.
    expect(array_column(rowsOf(productList(['sort' => 'title'])->inertiaProps('products.cards')), 'atTarget', 'title'))
        ->toBe(['Above per kilo' => false, 'Exact' => true, 'Paused' => false]);
});

<?php declare(strict_types=1);

use App\Enums\ProductCategory;
use App\Models\EmptySearch;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

/**
 * What the palette asks the server while someone types.
 *
 * @return TestResponse<JsonResponse>
 */
function search(string $term): TestResponse
{
    return test()->getJson(route('app.search', ['q' => $term]))->assertOk();
}

/**
 * @return list<string>
 */
function foundTitles(string $term): array
{
    $titles = search($term)->json('products.*.title');

    return is_array($titles) ? array_values(array_filter($titles, is_string(...))) : [];
}

it('finds this accounts recent products before anything is typed', function (): void {
    $user = User::factory()->create();
    Product::factory()->create(['user_id' => $user->id, 'title' => 'Arabica beans']);
    Product::factory()->create(['title' => 'Someone elses coffee']);

    $this->actingAs($user);

    expect(foundTitles(''))->toBe(['Arabica beans']);
});

it('searches only for a signed-in account', function (): void {
    $this->getJson(route('app.search', ['q' => 'coffee']))->assertUnauthorized();
});

it('finds an old product by name, not only the eight newest', function (): void {
    $user = User::factory()->create();
    $old = Product::factory()->for($user)->create(['title' => 'Arabica beans', 'created_at' => now()->subYear()]);
    Product::factory()->for($user)->count(9)->create();

    $this->actingAs($user);

    expect(foundTitles(''))->not->toContain('Arabica beans')
        ->and(search('ARABICA')->json('products.*.id'))->toBe([$old->id]);
});

it('finds products by shop and by category', function (): void {
    $user = User::factory()->create();
    $atJumbo = Product::factory()->for($user)->create(['title' => 'Coffee']);
    Shop::factory()->for($atJumbo)->create(['url' => 'https://www.jumbo.com/p/coffee']);
    Product::factory()->for($user)->categorised(ProductCategory::DairyEggs)->create(['title' => 'Milk']);
    Product::factory()->for($user)->create(['title' => 'Tea']);

    $this->actingAs($user);

    expect(foundTitles('jumbo'))->toBe(['Coffee'])
        ->and(foundTitles('dairy'))->toBe(['Milk']);
});

it('finds a product whether or not the accents are typed', function (): void {
    $user = User::factory()->create();
    Product::factory()->for($user)->create(['title' => 'Andrélon droogshampoo Verrassend Volume / Volume boost 250 ml']);
    Product::factory()->for($user)->create(['title' => 'Creme brulee']);

    $this->actingAs($user);

    expect(foundTitles('andrelon'))->toBe(['Andrélon droogshampoo Verrassend Volume / Volume boost 250 ml'])
        ->and(foundTitles('crème'))->toBe(['Creme brulee']);
});

it('treats LIKE wildcards in the search as plain text', function (): void {
    $user = User::factory()->create();
    Product::factory()->for($user)->create(['title' => '100% cocoa']);
    Product::factory()->for($user)->create(['title' => 'Plain tea']);

    $this->actingAs($user);

    expect(foundTitles('0%'))->toBe(['100% cocoa'])
        ->and(foundTitles('0_'))->toBeEmpty();
});

it('never finds another account\'s product', function (): void {
    $this->actingAs(User::factory()->create());
    Product::factory()->create(['title' => 'Someone elses coffee']);

    expect(foundTitles('coffee'))->toBeEmpty();
});

it('offers Upgrade to Pro only to a free account while Pro is on sale', function (): void {
    configureStripe();
    $this->actingAs(User::factory()->create());

    $this->get(route('app.changelog'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('auth.user.canUpgrade', true));

    $this->actingAs(User::factory()->create(['comped_until' => now()->addYear()]));

    $this->get(route('app.changelog'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('auth.user.canUpgrade', false));

    config()->set('plans.enabled', false);
    $this->actingAs(User::factory()->create());

    $this->get(route('app.changelog'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('auth.user.canUpgrade', false));
});

it('records a search that found nothing, once per person and term, counting repeats', function (): void {
    $user = User::factory()->create();
    Product::factory()->create(['user_id' => $user->id, 'title' => 'Arabica beans']);
    $this->actingAs($user);

    foreach (['  Stroop   Wafel ', 'stroop wafel'] as $term) {
        $this->postJson(route('app.search.empty'), ['term' => $term])->assertNoContent();
    }

    expect(EmptySearch::query()->sole()->only(['user_id', 'term', 'times']))->toBe(['user_id' => $user->id, 'term' => 'stroop wafel', 'times' => 2]);
});

it('does not record a search that matches a product by title or shop, or one too short to mean much', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'title' => 'Arabica beans']);
    Shop::factory()->for($product)->create(['url' => 'https://beanshop.test/p/1']);
    $this->actingAs($user);

    foreach (['arabica', 'beanshop', 'zz'] as $term) {
        $this->postJson(route('app.search.empty'), ['term' => $term])->assertNoContent();
    }

    expect(EmptySearch::query()->count())->toBe(0);
});

it('stops recording after thirty empty searches a minute', function (): void {
    $this->actingAs(User::factory()->create());

    foreach (range(1, 35) as $index) {
        $this->postJson(route('app.search.empty'), ['term' => "nothing {$index}"]);
    }

    expect(EmptySearch::query()->count())->toBe(30);
});

it('forgets an empty search six months after it was last searched', function (): void {
    $user = User::factory()->create();
    EmptySearch::record($user, 'old search');
    EmptySearch::query()->update(['last_searched_at' => now()->subMonths(7)]);
    EmptySearch::record($user, 'recent search');

    $this->artisan('model:prune', ['--model' => [EmptySearch::class]]);

    expect(EmptySearch::query()->pluck('term')->all())->toBe(['recent search']);
});

it('shows a product with its photo, best price and shop', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'title' => 'Arabica beans']);
    Shop::factory()->for($product)->create(['url' => 'https://beans.test/p/1', 'current_price' => '4.99', 'currency' => 'EUR']);
    $product->refresh()->recomputeCheapestShop();
    $this->actingAs($user);

    search('arabica')->assertJsonPath('products.0.detail', '€4.99 · beans.test');
});

it('lists a matching shop once, by host or by name, leading to the products at that shop', function (): void {
    config()->set('site.shop_names', ['ah.nl' => 'Albert Heijn']);
    $user = User::factory()->create();
    foreach (['Coffee', 'Tea'] as $title) {
        Shop::factory()->for(Product::factory()->for($user)->create(['title' => $title]))->create(['url' => "https://www.supspace.nl/p/{$title}"]);
    }
    Shop::factory()->for(Product::factory()->for($user)->create())->create(['url' => 'https://www.ah.nl/p/1']);
    $this->actingAs($user);

    expect(search('supspace')->json('shops.*.host'))->toBe(['supspace.nl'])
        ->and(search('albert')->json('shops.0'))->toMatchArray(['host' => 'ah.nl', 'name' => 'Albert Heijn', 'isNamed' => true]);
});

it('finds a shop on a subdomain by its name, and names it', function (): void {
    config()->set('site.shop_names', ['ah.nl' => 'Albert Heijn']);
    $user = User::factory()->create();
    Shop::factory()->for(Product::factory()->for($user)->create())->create(['url' => 'https://offers.ah.nl/p/1']);
    $this->actingAs($user);

    expect(search('albert')->json('shops.0'))->toMatchArray(['host' => 'offers.ah.nl', 'name' => 'Albert Heijn', 'isNamed' => true]);
});

it('lists no shop the account follows nothing at, and no switched-off shop', function (): void {
    $user = User::factory()->create();
    Shop::factory()->for(Product::factory()->create())->create(['url' => 'https://supspace.nl/p/1']);
    Shop::factory()->inactive()->for(Product::factory()->for($user)->create())->create(['url' => 'https://supspace.nl/p/2']);
    $this->actingAs($user);

    search('supspace')->assertJsonPath('shops', []);
});

it('starts searching at two letters, and shows the newest products before that', function (): void {
    $user = User::factory()->create();
    Product::factory()->for($user)->create(['title' => 'Arabica beans', 'created_at' => now()->subYear()]);
    Product::factory()->for($user)->count(8)->create(['title' => 'Tea']);
    Shop::factory()->for(Product::factory()->for($user)->create(['title' => 'Tea']))->create(['url' => 'https://ah.nl/p/1']);
    $this->actingAs($user);

    expect(search('a')->assertJsonPath('shops', [])->json('products.*.title'))->not->toContain('Arabica beans')
        ->and(foundTitles('ar'))->toContain('Arabica beans');
});

it('lists a department or category the account has products in, leading to the products in it', function (): void {
    $user = User::factory()->create();
    Product::factory()->for($user)->categorised(ProductCategory::PetFood)->create(['title' => 'Kibble']);
    Product::factory()->for($user)->categorised(ProductCategory::CoffeeTea)->create(['title' => 'Arabica beans']);
    $this->actingAs($user);

    expect(search('pet')->json('categories.*.key'))->toBe(['pets'])
        ->and(search('dairy')->json('categories'))->toBe([]);
});

it('finds a product at a shop by the shop name, and does not record that search as empty', function (): void {
    config()->set('site.shop_names', ['ah.nl' => 'Albert Heijn']);
    $user = User::factory()->create();
    Shop::factory()->for(Product::factory()->for($user)->create(['title' => 'Dish soap']))->create(['url' => 'https://www.ah.nl/p/1']);
    Shop::factory()->for(Product::factory()->for($user)->create(['title' => 'Coffee']))->create(['url' => 'https://www.jumbo.com/p/1']);
    $this->actingAs($user);

    expect(foundTitles('albert'))->toBe(['Dish soap']);

    $this->postJson(route('app.search.empty'), ['term' => 'albert'])->assertNoContent();

    expect(EmptySearch::query()->count())->toBe(0);
});

it('lists no category that only another account has products in', function (): void {
    Product::factory()->categorised(ProductCategory::DairyEggs)->create(['title' => 'Milk']);
    $this->actingAs(User::factory()->create());

    search('dairy')->assertJsonPath('categories', []);
});

it('shows a small copy of the product photo, where the shop can resize it', function (): void {
    $user = User::factory()->create();
    Product::factory()->for($user)->create(['title' => 'Arabica beans', 'image_url' => 'https://static.ah.nl/dam/product/AHI_1?revLabel=1&rendition=800x800_WEBP&fileType=binary']);
    $this->actingAs($user);

    expect(search('')->json('products.0.image'))->toContain('rendition=200x200_WEBP');
});

it('lists a shop whose host starts with the search before one that only contains it', function (): void {
    $user = User::factory()->create();

    foreach (['powersupplements.nl', 'realsupps.nl', 'supermarkt.nl', 'superfoodstore.nl', 'supspace.nl'] as $host) {
        Shop::factory()->for(Product::factory()->for($user)->create())->create(['url' => "https://{$host}/p/1"]);
    }

    $this->actingAs($user);

    expect(search('sup')->json('shops.*.host'))->toBe(['superfoodstore.nl', 'supermarkt.nl', 'supspace.nl', 'powersupplements.nl']);
});

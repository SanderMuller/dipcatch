<?php declare(strict_types=1);

use App\Enums\ProductCategory;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Support\FilterSuggestions;

/**
 * Coffee at jumbo.com, dish soap at ah.nl.
 */
function searchSuggestionAccount(): User
{
    $user = User::factory()->create();
    $coffee = Product::factory()->for($user)->categorised(ProductCategory::CoffeeTea)->create(['title' => 'Aroma Rood']);
    $soap = Product::factory()->for($user)->categorised(ProductCategory::Cleaning)->create(['title' => 'Dish soap']);
    Shop::factory()->for($coffee)->create(['url' => 'https://www.jumbo.com/p/coffee']);
    Shop::factory()->for($soap)->create(['url' => 'https://www.ah.nl/p/soap']);

    return $user;
}

/**
 * What the list offers beside a search, by key.
 *
 * @param  array<string, string>  $filters
 * @return list<mixed>
 */
function searchSuggestionKeys(string $search, array $filters = []): array
{
    return array_column(rowsOf(productList(['q' => $search, ...$filters])->inertiaProps('searchSuggestions')), 'key');
}

it('offers the shop a search names, and filters by it in place of the search', function (): void {
    $this->actingAs(searchSuggestionAccount());

    $list = productList(['q' => 'jumbo']);

    // A chip takes the place of the search in the browser.
    expect($list->inertiaProps('products.emptyMessage'))->toBe('No product matches that search.')
        ->and(searchSuggestionKeys('jumbo'))->toBe(['jumbo.com'])
        ->and(listedTitles(['shop' => 'jumbo.com']))->toBe(['Aroma Rood']);
});

it('offers a shop by its name as people say it', function (): void {
    config()->set('site.shop_names', ['ah.nl' => 'Albert Heijn']);
    $this->actingAs(searchSuggestionAccount());

    expect(productList(['q' => 'albert'])->inertiaProps('searchSuggestions'))->toHaveCount(1)
        ->and(productList(['q' => 'albert'])->inertiaProps('searchSuggestions.0'))->toMatchArray(['kind' => 'shop', 'key' => 'ah.nl', 'label' => 'Albert Heijn']);
});

it('offers a department over its own categories, and a category the account uses', function (): void {
    $this->actingAs(searchSuggestionAccount());

    expect(searchSuggestionKeys('food'))->toBe(['food'])
        ->and(searchSuggestionKeys('coffee'))->toBe(['food.coffee_tea'])
        ->and(listedTitles(['category' => 'food.coffee_tea']))->toBe(['Aroma Rood']);
});

it('offers no shop or category the account follows nothing in, and nothing for one letter', function (): void {
    $this->actingAs(searchSuggestionAccount());

    expect(searchSuggestionKeys('dairy'))->toBeEmpty()
        ->and(searchSuggestionKeys('j'))->toBeEmpty()
        ->and(searchSuggestionKeys('jumbo', ['shop' => 'jumbo.com']))->toBeEmpty();
});

it('ignores a category key that is not one', function (): void {
    $this->actingAs(searchSuggestionAccount());

    expect(productList(['q' => 'coffee', 'category' => 'nonsense'])->inertiaProps('filters'))
        ->toMatchArray(['category' => '', 'search' => 'coffee']);
});

it('does not offer the category already chosen', function (): void {
    $this->actingAs(searchSuggestionAccount());

    expect(searchSuggestionKeys('coffee', ['category' => 'food.coffee_tea']))->toBeEmpty();
});

it('offers shops before categories, and at most three', function (): void {
    $groups = ['food' => [ProductCategory::CoffeeTea]];

    expect(FilterSuggestions::for('co', ['coolblue.nl', 'coop.nl', 'cool.com', 'costco.nl'], $groups, except: []))
        ->toHaveCount(3)
        ->each(fn ($suggestion) => $suggestion->kind->toBe('shop'))
        ->and(array_column(FilterSuggestions::for('co', ['coop.nl'], $groups, except: []), 'kind'))->toBe(['shop', 'category']);
});

it('offers a shop whose host starts with the search first', function (): void {
    expect(array_column(FilterSuggestions::for('sup', ['powersupplements.nl', 'realsupps.nl', 'supspace.nl'], [], except: []), 'key'))
        ->toBe(['supspace.nl', 'powersupplements.nl', 'realsupps.nl']);
});

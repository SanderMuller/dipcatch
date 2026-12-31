<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Enums\ProductCategory;
use App\Enums\ProductDepartment;
use App\Models\Product;
use App\Support\Favicon;
use App\Support\FilterSuggestions;
use App\Support\HeadlinePrice;
use App\Support\PriceVerdicts;
use App\Support\ProductList\ProductListQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/**
 * The product list page. `resources/js/types/product-list.ts` has the shapes.
 */
final class ProductListPresenter
{
    /**
     * One page of cards. Sorted by drop, the products at their alert price
     * come first, then the ones on discount, then the rest: the card that
     * opens a group carries the line above it.
     *
     * @return array{cards: list<array<string, mixed>>, emptyMessage: string|null, pagination: array<string, mixed>}
     */
    public static function products(ProductListQuery $list): array
    {
        $page = $list->products();
        $headlines = HeadlinePrice::forProducts($page->items());
        $verdicts = PriceVerdicts::forProducts($page->items(), $headlines);
        $dividers = self::dividers($list->groupSizes());
        $position = $page->firstItem() ?? 0;
        $cards = [];

        foreach ($page->items() as $product) {
            $cards[] = [
                ...(array) ProductPresenter::card($product, $headlines[$product->id], $verdicts[$product->id] ?? null),
                'divider' => $dividers[$position++] ?? null,
            ];
        }

        return [
            'cards' => $cards,
            'emptyMessage' => $cards === [] ? $list->filter->emptyMessage() : null,
            'pagination' => self::pagination($page),
        ];
    }

    /**
     * @return list<array{value: string, label: string, allLabel: string, categories: list<array{value: string, label: string}>}>
     */
    public static function categoryGroups(ProductListQuery $list): array
    {
        $groups = [];

        foreach ($list->categoryGroups() as $value => $categories) {
            $label = ProductDepartment::from($value)->label();
            $groups[] = [
                'value' => $value,
                'label' => $label,
                'allLabel' => __('All :department', ['department' => Str::lcfirst($label)]),
                'categories' => array_map(static fn (ProductCategory $category): array => ['value' => $category->value, 'label' => $category->label()], $categories),
            ];
        }

        return $groups;
    }

    /**
     * The shops and categories the search names, less the ones already on.
     *
     * @return list<array{kind: 'shop'|'category', key: string, label: string, favicon: string|null}>
     */
    public static function searchSuggestions(ProductListQuery $list): array
    {
        $filter = $list->filter;

        return array_map(
            static fn (array $suggestion): array => [...$suggestion, 'favicon' => $suggestion['kind'] === 'shop' ? Favicon::url($suggestion['key']) : null],
            FilterSuggestions::for($filter->search, $list->shopHosts(), $list->categoryGroups(), except: [$filter->shop, $filter->category]),
        );
    }

    /**
     * The line above a group, by the position of the group's first card. Only
     * when the list holds more than one group: a line above everything names
     * nothing.
     *
     * @param  array{0: int, 1: int, 2: int}|null  $sizes
     * @return array<int, array{key: string, label: string}>
     */
    private static function dividers(?array $sizes): array
    {
        if ($sizes === null) {
            return [];
        }

        [$atAlert, $onDiscount, $rest] = $sizes;
        $lines = [];

        if ($atAlert > 0 && $onDiscount + $rest > 0) {
            $lines[1] = ['key' => 'at-alert', 'label' => __('At your alert price')];
        }

        if ($atAlert > 0 && $onDiscount > 0) {
            $lines[$atAlert + 1] = ['key' => 'discount', 'label' => __('On discount now')];
        }

        if ($atAlert + $onDiscount > 0 && $rest > 0) {
            $lines[$atAlert + $onDiscount + 1] = ['key' => 'drop', 'label' => __('No discount right now')];
        }

        return $lines;
    }

    /**
     * @param  LengthAwarePaginator<int, Product>  $page
     * @return array{page: int, lastPage: int, from: int|null, to: int|null, total: int}
     */
    private static function pagination(LengthAwarePaginator $page): array
    {
        return [
            'page' => $page->currentPage(),
            'lastPage' => $page->lastPage(),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
            'total' => $page->total(),
        ];
    }
}

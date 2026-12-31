<?php declare(strict_types=1);

namespace App\Support\ProductList;

use App\Enums\ProductCategory;
use SanderMuller\FluentValidation\ValidatedInput;

/**
 * What the product list is narrowed to and sorted by, as its address states
 * it. A value the list does not offer reads as no filter: the address is an
 * open door, and an old bookmark must still open the page.
 */
final readonly class ProductListFilter
{
    /** The filter for products without a category. No category or department uses this key. */
    public const string NO_CATEGORY = 'none';

    public const string DEFAULT_SORT = 'biggest_drop';

    /** The sort keys, each named after what comes first. */
    private const array SORTS = [self::DEFAULT_SORT, 'created_at', 'title', 'cheapest_price'];

    private const array STATUSES = ['all', 'active', 'paused'];

    /**
     * @param  string  $status  all, active or paused
     * @param  string  $category  a department key, a category key, NO_CATEGORY, or empty for all
     * @param  string  $shop  a shop host, or empty for all: products tracked at that shop
     * @param  bool  $discounted  only products in an active drop, at their alert price, or with a deal running now at their cheapest or best-value shop
     * @param  bool  $bestBuy  only the products the chosen shop is the best buy for, as the dashboard counts them
     * @param  bool  $onList  only the products on the shopping list, crossed off or not
     */
    public function __construct(
        public string $search = '',
        public string $status = 'all',
        public string $category = '',
        public string $shop = '',
        public bool $discounted = false,
        public bool $bestBuy = false,
        public bool $onList = false,
        public string $sort = self::DEFAULT_SORT,
    ) {}

    /**
     * @param  string|null  $rememberedSort  the sort this browser last chose; one in the address wins
     */
    public static function fromInput(ValidatedInput $input, ?string $rememberedSort): self
    {
        $status = $input->nullableString('status');
        $category = $input->nullableString('category') ?? '';
        $shop = $input->nullableString('shop') ?? '';
        $sort = $input->nullableString('sort');

        return new self(
            search: $input->nullableString('q') ?? '',
            status: in_array($status, self::STATUSES, strict: true) ? $status : 'all',
            category: $category === self::NO_CATEGORY || ProductCategory::leavesFor($category) !== null ? $category : '',
            shop: $shop,
            discounted: $input->boolean('discounted'),
            // Means nothing without a shop.
            bestBuy: $shop !== '' && $input->boolean('bestBuy'),
            onList: $input->boolean('onList'),
            sort: array_find([$sort, $rememberedSort], self::isSort(...)) ?? self::DEFAULT_SORT,
        );
    }

    public static function isSort(?string $sort): bool
    {
        return in_array($sort, self::SORTS, strict: true);
    }

    /**
     * Why the list is empty. A message names the one filter that emptied it;
     * with more than one on, it speaks of the filter as a whole.
     */
    public function emptyMessage(): string
    {
        $filters = count(array_filter([$this->search !== '', $this->status !== 'all', $this->category !== '', $this->shop !== '', $this->onList]));

        if ($this->discounted) {
            return $filters > 0 ? __('No product in this filter has a discount right now.') : __('No product has a discount right now.');
        }

        if ($filters > 1) {
            return __('No product matches this filter.');
        }

        return $this->emptyMessageOfOneFilter();
    }

    private function emptyMessageOfOneFilter(): string
    {
        return match (true) {
            $this->bestBuy => __('No product has its best buy at that shop right now.'),
            $this->onList => __('Nothing on your shopping list.'),
            $this->search !== '' => __('No product matches that search.'),
            $this->category === self::NO_CATEGORY => __('Every product has a category.'),
            $this->category !== '' => __('No product in that category.'),
            $this->shop !== '' => __('No product at that shop.'),
            $this->status !== 'all' => __('No product matches this filter.'),
            default => __('Nothing tracked yet.'),
        };
    }
}

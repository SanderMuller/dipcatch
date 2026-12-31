<?php declare(strict_types=1);

namespace App\Support\ProductList;

use App\Enums\ProductCategory;
use App\Enums\ProductDepartment;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Support\DashboardDigest;
use App\Support\SearchText;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder as EloquentQueryBuilder;
use Illuminate\Support\Collection;

/**
 * One account's product list under one filter: the products, the groups they
 * come in, and the filters worth offering. Every query is scoped to the
 * account; nothing else enforces it.
 */
final class ProductListQuery
{
    /** Fills whole rows at one, two, three and four cards across. */
    private const int PER_PAGE = 24;

    /**
     * The group of a product sorted by drop. 0: at its alert price, as
     * {@see Product::AT_TARGET_SQL} reads it; 1: in a drop, or with a deal as the "Only
     * discounts" switch reads one; 2: the rest. With a shop chosen, the alert
     * price and the drop count only where that shop has the price they are
     * read at (`alert_here`, `price_here`), as the switch has it.
     */
    private const string LIST_GROUP = 'CASE WHEN (' . Product::AT_TARGET_SQL . ') AND alert_here > 0 THEN 0'
        . ' WHEN (biggest_drop >= 0.5 AND price_here > 0) OR deals_now > 0 THEN 1'
        . ' ELSE 2 END';

    /** @var list<string>|null */
    private ?array $bestBuyIds = null;

    /** @var array<string, list<ProductCategory>>|null */
    private ?array $categoryGroups = null;

    /** @var list<string>|null */
    private ?array $shopHosts = null;

    public function __construct(
        private readonly User $user,
        public readonly ProductListFilter $filter,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Product>
     */
    public function products(): LengthAwarePaginator
    {
        // By drop, the groups come first: at the alert price, then on
        // discount, then the rest.
        $query = $this->isGrouped()
            ? $this->grouped()->orderBy('list_group')
            : $this->filtered();

        return $query
            ->with(['cheapestShop', 'shops', 'latestPriceDropEvent'])
            // A product not in a drop, or with no price yet, sorts last
            // whichever way the list runs, rather than heading a list of
            // drops with rows that have none.
            ->orderByRaw(self::orderBy($this->filter->sort))
            // A tie has to break the same way every time, or a row can appear
            // on two pages and another on none. The ids are UUIDv7, so this
            // also reads as newest first.
            ->orderBy('id', 'desc')
            ->paginate(self::PER_PAGE);
    }

    /**
     * How many products sit in each group, when the list is sorted by drop:
     * a line goes where a group starts. Counted, not read off the page, so
     * the line still shows when a group ends on the last card of a page.
     *
     * @return array{0: int, 1: int, 2: int}|null at the alert price, on discount, the rest
     */
    public function groupSizes(): ?array
    {
        if (! $this->isGrouped()) {
            return null;
        }

        $sizes = Product::query()->fromSub($this->grouped(), 'grouped')
            ->selectRaw('list_group, COUNT(*) AS size')
            ->groupBy('list_group')
            ->pluck('size', 'list_group');

        $size = static fn (int $group): int => is_numeric($sizes[$group] ?? null) ? (int) $sizes[$group] : 0;

        return [$size(0), $size(1), $size(2)];
    }

    /**
     * The shops the account tracks a product at, within the category filter:
     * on "Food & drinks", only the shops that carry one of its food products.
     * The selected shop stays offered when the category leaves it out, or
     * the select would show a blank value.
     *
     * @return list<string>
     */
    public function shopHosts(): array
    {
        if ($this->shopHosts !== null) {
            return $this->shopHosts;
        }

        $hosts = Shop::query()
            ->where('active', true)
            ->whereHas('product', fn (EloquentQueryBuilder $product): EloquentQueryBuilder => $this->inCategory($product->where('user_id', $this->user->id)))
            ->distinct()
            ->orderBy('host')
            ->pluck('host')
            ->filter(fn (mixed $host): bool => is_string($host) && $host !== '')
            ->values()
            ->all();

        if ($this->filter->shop !== '' && ! in_array($this->filter->shop, $hosts, strict: true)) {
            $hosts[] = $this->filter->shop;
        }

        return $this->shopHosts = $hosts;
    }

    /**
     * The categories the account uses. The current filter stays offered even
     * when its last product was just cleared, or the select would show a
     * blank value.
     *
     * @return array<string, list<ProductCategory>> department value => categories
     */
    public function categoryGroups(): array
    {
        if ($this->categoryGroups !== null) {
            return $this->categoryGroups;
        }

        /** @var Collection<int, ProductCategory> $used the column is cast, so pluck() yields enums */
        $used = $this->ownProducts()->whereNotNull('category')->distinct()->pluck('category');
        $selectedCategory = ProductCategory::tryFrom($this->filter->category);

        if ($selectedCategory !== null) {
            $used->push($selectedCategory);
        }

        $selectedDepartment = ProductDepartment::tryFrom($this->filter->category)?->value;
        $offered = array_map(
            static fn (array $categories): array => array_values(array_filter($categories, $used->contains(...))),
            ProductCategory::grouped(),
        );

        return $this->categoryGroups = array_filter(
            $offered,
            static fn (array $categories, string $department): bool => $categories !== [] || $department === $selectedDepartment,
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** Kept while selected, for the same reason as {@see categoryGroups()}. */
    public function offersNoCategory(): bool
    {
        return $this->filter->category === ProductListFilter::NO_CATEGORY || $this->ownProducts()->whereNull('category')->exists();
    }

    /** Kept while on, so the switch that emptied the list can turn it off. */
    public function offersOnList(): bool
    {
        return $this->filter->onList || $this->ownProducts()->onShoppingList()->exists();
    }

    private function isGrouped(): bool
    {
        return $this->filter->sort === ProductListFilter::DEFAULT_SORT;
    }

    /**
     * @return EloquentQueryBuilder<Product>
     */
    private function ownProducts(): EloquentQueryBuilder
    {
        return Product::query()->where('user_id', $this->user->id);
    }

    /**
     * @param  EloquentQueryBuilder<Product>  $query
     * @return EloquentQueryBuilder<Product>
     */
    private function inCategory(EloquentQueryBuilder $query): EloquentQueryBuilder
    {
        if ($this->filter->category === ProductListFilter::NO_CATEGORY) {
            return $query->whereNull('category');
        }

        $categories = ProductCategory::leavesFor($this->filter->category);

        return $categories === null ? $query : $query->whereIn('category', $categories);
    }

    /**
     * The account's products under the list's search and filters, before
     * sorting and paging.
     *
     * @return EloquentQueryBuilder<Product>
     */
    private function filtered(): EloquentQueryBuilder
    {
        $filter = $this->filter;

        return $this->inCategory($this->ownProducts())
            ->when($filter->search !== '', fn (EloquentQueryBuilder $query): EloquentQueryBuilder => $query->whereRaw(
                SearchText::column('title') . ' LIKE ?',
                [...SearchText::bindings(), '%' . SearchText::fold($filter->search) . '%'],
            ))
            ->when($filter->status !== 'all', fn (EloquentQueryBuilder $query): EloquentQueryBuilder => $query->where('active', $filter->status === 'active'))
            // With best buys on, the offers come from the same rule as the dashboard badge, below.
            ->when($filter->discounted && ! $filter->bestBuy, fn (EloquentQueryBuilder $query): EloquentQueryBuilder => $query->where(
                fn (EloquentQueryBuilder $discount): EloquentQueryBuilder => $filter->shop === ''
                    ? DiscountedProducts::anywhere($discount)
                    : DiscountedProducts::at($discount, $filter->shop),
            ))
            ->when($filter->onList, fn (EloquentQueryBuilder $query): EloquentQueryBuilder => $query->onShoppingList())
            ->when($filter->bestBuy, fn (EloquentQueryBuilder $query): EloquentQueryBuilder => $query->whereKey($this->bestBuyIds()))
            ->when($filter->shop !== '', fn (EloquentQueryBuilder $query): EloquentQueryBuilder => $query->whereHas(
                'shops',
                fn (EloquentQueryBuilder $shops): EloquentQueryBuilder => $shops->where('host', $filter->shop)->where('active', true),
            ));
    }

    /**
     * The best buys at the chosen shop, read once per request: the list and
     * the group sizes both filter on them, and each read loads the account's
     * products and shops.
     *
     * @return list<string>
     */
    private function bestBuyIds(): array
    {
        return $this->bestBuyIds ??= DashboardDigest::bestBuyIds($this->user, $this->filter->shop, onOfferOnly: $this->filter->discounted);
    }

    /**
     * The filtered products with what the sort and the groups read: the live
     * drop, the deals running at the shops a card names, and the group.
     * Wrapped, so the group can be computed from the two subqueries.
     *
     * @return EloquentQueryBuilder<Product>
     */
    private function grouped(): EloquentQueryBuilder
    {
        $host = $this->filter->shop;
        // With a shop chosen, a deal there counts, as the "Only discounts"
        // switch has it; otherwise a deal at a shop the card names.
        $shops = $host === ''
            ? Shop::query()->where(DiscountedProducts::isHeadlineShop(...))
            : Shop::query()->whereColumn('shops.product_id', 'products.id')->where('host', $host)->where('active', true);

        $inner = $this->filtered()->addSelect([
            'biggest_drop' => Product::liveDropPercentQuery(),
            'deals_now' => DiscountedProducts::dealRunningNow($shops->selectRaw('COUNT(*)')),
        ]);

        if ($host === '') {
            $inner->selectRaw('1 AS price_here, 1 AS alert_here');
        } else {
            $countHere = static fn (callable $which): EloquentQueryBuilder => Shop::query()->selectRaw('COUNT(*)')
                ->whereColumn('shops.product_id', 'products.id')
                ->where('host', $host)
                ->where($which(...));

            $inner->addSelect([
                'price_here' => $countHere(DiscountedProducts::isHeadlineShop(...)),
                'alert_here' => $countHere(DiscountedProducts::isTargetShop(...)),
            ]);
        }

        return Product::query()->fromSub($inner, 'products')->select('*')->selectRaw(self::LIST_GROUP . ' AS list_group');
    }

    /**
     * The ORDER BY for one sort key, written out rather than assembled: the
     * query builder takes a literal string here, and a clause built from
     * parts is exactly what that rule is guarding against.
     *
     * Empty values go last either way, so a list of drops does not open with
     * rows that have none, and a list by price does not open with rows that
     * have no price yet.
     *
     * @return literal-string
     */
    private static function orderBy(string $sort): string
    {
        return match ($sort) {
            // Postgres orders capitals before lowercase, so "apple" would
            // follow "Zest" without this.
            'title' => 'LOWER(title) asc',
            'cheapest_price' => 'cheapest_price asc NULLS LAST',
            ProductListFilter::DEFAULT_SORT => 'biggest_drop desc NULLS LAST',
            default => 'created_at desc',
        };
    }
}

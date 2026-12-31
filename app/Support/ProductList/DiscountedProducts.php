<?php declare(strict_types=1);

namespace App\Support\ProductList;

use App\Models\Product;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Builder as EloquentQueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Which products are on discount, in SQL: at any shop, or at one shop. The
 * "Only discounts" switch and the groups of the product list both read it.
 */
final readonly class DiscountedProducts
{
    /**
     * At the alert price, in a drop, or with a deal at either shop a card
     * names: the lowest price, or the best value it leads with.
     *
     * @param  EloquentQueryBuilder<Product>  $query
     * @return EloquentQueryBuilder<Product>
     */
    public static function anywhere(EloquentQueryBuilder $query): EloquentQueryBuilder
    {
        return $query
            ->where(fn (EloquentQueryBuilder $alert): EloquentQueryBuilder => $alert->atTarget())
            ->orWhere(fn (EloquentQueryBuilder $drop): EloquentQueryBuilder => $drop->inVisibleDrop())
            ->orWhereHas('cheapestShop', self::dealRunningNow(...))
            // A string column beside a uuid key: cast for PostgreSQL.
            ->orWhereExists(self::dealRunningNow(
                Shop::query()->select(DB::raw(1))->whereRaw('CAST(shops.id AS TEXT) = products.best_value_shop_id'),
            ));
    }

    /**
     * On discount at this shop itself: a deal running there, or a drop to or
     * the alert price at the price there, which is the lowest price or the
     * best value.
     *
     * @param  EloquentQueryBuilder<Product>  $query
     * @return EloquentQueryBuilder<Product>
     */
    public static function at(EloquentQueryBuilder $query, string $host): EloquentQueryBuilder
    {
        $priceThere = fn (EloquentQueryBuilder $there): EloquentQueryBuilder => $there
            ->whereHas('cheapestShop', fn (EloquentQueryBuilder $shop): EloquentQueryBuilder => $shop->where('host', $host))
            ->orWhereExists(Shop::query()
                ->select(DB::raw(1))
                ->whereRaw('CAST(shops.id AS TEXT) = products.best_value_shop_id')
                ->where('host', $host));
        $alertThere = Shop::query()
            ->select(DB::raw(1))
            ->whereColumn('shops.product_id', 'products.id')
            ->where('host', $host)
            ->where(self::isTargetShop(...));

        return $query
            ->whereHas('shops', fn (EloquentQueryBuilder $shop): EloquentQueryBuilder => self::dealRunningNow($shop->where('host', $host)->where('active', true)))
            ->orWhere(fn (EloquentQueryBuilder $drop): EloquentQueryBuilder => $drop->inVisibleDrop()->where($priceThere))
            ->orWhere(fn (EloquentQueryBuilder $alert): EloquentQueryBuilder => $alert->atTarget()->whereExists($alertThere));
    }

    /**
     * The shop with the lowest price or the best value.
     *
     * @param  EloquentQueryBuilder<Shop>  $shop
     * @return EloquentQueryBuilder<Shop>
     */
    public static function isHeadlineShop(EloquentQueryBuilder $shop): EloquentQueryBuilder
    {
        return $shop->whereColumn('shops.id', 'products.cheapest_shop_id')
            ->orWhereRaw('CAST(shops.id AS TEXT) = products.best_value_shop_id');
    }

    /**
     * The shop a target is met at: the one a `pack` target is pinned to,
     * never a cheaper pack elsewhere; else the lowest price or best value.
     *
     * @param  EloquentQueryBuilder<Shop>  $shop
     * @return EloquentQueryBuilder<Shop>
     */
    public static function isTargetShop(EloquentQueryBuilder $shop): EloquentQueryBuilder
    {
        return $shop
            ->where(fn (EloquentQueryBuilder $pinned): EloquentQueryBuilder => $pinned
                ->whereRaw("products.unit_price_target_unit = 'pack'")
                ->whereColumn('shops.id', 'products.unit_price_target_shop_id'))
            ->orWhere(fn (EloquentQueryBuilder $headline): EloquentQueryBuilder => $headline
                ->whereRaw("(products.unit_price_target_unit IS NULL OR products.unit_price_target_unit <> 'pack')")
                ->where(self::isHeadlineShop(...)));
    }

    /**
     * A deal at the shop running now: a promotion window that has started and
     * not ended, or a bundle offer the price was read at. The same rules as
     * PromotionWindow::isRunning() and Shop::liveBundleOffer().
     *
     * @param  EloquentQueryBuilder<Shop>  $shop
     * @return EloquentQueryBuilder<Shop>
     */
    public static function dealRunningNow(EloquentQueryBuilder $shop): EloquentQueryBuilder
    {
        $now = now();

        return $shop->where(fn (EloquentQueryBuilder $deal): EloquentQueryBuilder => $deal
            ->where(fn (EloquentQueryBuilder $promotion): EloquentQueryBuilder => $promotion
                ->where('promotion_ends_at', '>=', $now)
                ->where(fn (EloquentQueryBuilder $started): EloquentQueryBuilder => $started
                    ->whereNull('promotion_starts_at')
                    ->orWhere('promotion_starts_at', '<=', $now)))
            ->orWhere(fn (EloquentQueryBuilder $bundle): EloquentQueryBuilder => $bundle
                ->where('bundle_quantity', '>=', 2)
                ->where('bundle_total_price', '>=', 0.01)
                // `* 1.0`: SQLite divides two whole numbers as integers.
                ->whereRaw('ROUND(bundle_total_price * 1.0 / NULLIF(bundle_quantity, 0), 2) = current_price')
                ->whereRaw('ROUND(bundle_total_price * 1.0 / NULLIF(bundle_quantity, 0), 2) < COALESCE(single_item_price, current_price)')));
    }
}

<?php declare(strict_types=1);

namespace App\Support;

use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder as EloquentQueryBuilder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * The products one account's dashboard lists: at their alert price, in a
 * drop, and the last ones added. Every query is scoped to the account;
 * nothing else enforces it.
 */
final readonly class DashboardProducts
{
    private const int CARDS = 6;

    private const int RECENT = 5;

    public function __construct(private User $user) {}

    /**
     * Active products at or under the alert price their owner set.
     *
     * @return EloquentCollection<int, Product>
     */
    public function atAlert(): EloquentCollection
    {
        return $this->ownProducts()
            ->atTarget()
            ->with(['cheapestShop', 'shops', 'latestPriceDropEvent'])
            // PostgreSQL sorts NULL first when descending: a product that never alerted goes last.
            ->orderByRaw('last_notified_at is null')
            ->latest('last_notified_at')
            ->latest('updated_at')
            ->limit(self::CARDS)
            ->get();
    }

    /**
     * Products currently below the threshold that alerted on them. `$except`
     * is left out in the query, not after it, so the cards still fill.
     *
     * @param  EloquentCollection<int, Product>  $except
     * @return EloquentCollection<int, Product>
     */
    public function drops(EloquentCollection $except): EloquentCollection
    {
        return $this->ownProducts()
            ->whereKeyNot($except->modelKeys())
            // As "Only discounts" on the product list: a drop the card shows a
            // badge for, not a price that has climbed back to its reference.
            ->inVisibleDrop()
            ->with(['cheapestShop', 'shops', 'latestPriceDropEvent'])
            // Biggest first: the drop worth acting on leads, not the newest.
            ->orderByDesc(Product::liveDropPercentQuery())
            ->latest('last_notified_at')
            ->limit(self::CARDS)
            ->get();
    }

    /**
     * The most recently tracked products, drops or not. Carries no `active`
     * filter, so an empty result also answers "has this account any product
     * at all" without a second query.
     *
     * @return EloquentCollection<int, Product>
     */
    public function recent(): EloquentCollection
    {
        return $this->ownProducts()
            ->withCount('shops')
            ->latest('created_at')
            ->limit(self::RECENT)
            ->get();
    }

    /** DipCatch only pays off once a product is tracked at more than one shop. */
    public function comparesShops(): bool
    {
        return $this->ownProducts()->has('shops', '>=', 2)->exists();
    }

    /**
     * @return EloquentQueryBuilder<Product>
     */
    private function ownProducts(): EloquentQueryBuilder
    {
        return Product::query()->where('user_id', $this->user->id);
    }
}

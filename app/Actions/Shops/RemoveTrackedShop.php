<?php declare(strict_types=1);

namespace App\Actions\Shops;

use App\Models\Product;
use App\Models\Shop;
use Illuminate\Support\Facades\DB;

/**
 * Takes one shop off a product and settles which shop is cheapest without it.
 */
final readonly class RemoveTrackedShop
{
    public function __invoke(Product $product, Shop $shop): void
    {
        // One transaction: `Shop::booted()` has no deleted hook, so the
        // recompute is this action's job, and a failure between the two would
        // leave `cheapest_shop_id` pointing at a row that no longer exists.
        DB::transaction(static function () use ($product, $shop): void {
            $shop->delete();
            $product->recomputeCheapestShop();
        });

        $product->refresh()->load('shops');
    }
}

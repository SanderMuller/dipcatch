<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Http\Web\Data\ProductCard;
use App\Models\Product;
use App\Models\User;
use App\Support\DashboardDigest;
use App\Support\DashboardProducts;
use App\Support\HeadlinePrice;
use App\Support\PriceVerdicts;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * What the account is watching, what dropped, and where to shop this week.
 * `resources/js/types/dashboard.ts` has the shapes.
 */
final class DashboardPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function of(User $user): array
    {
        $products = new DashboardProducts($user);
        $atAlert = $products->atAlert();
        $drops = $products->drops(except: $atAlert);
        $recent = $products->recent();
        $newest = $recent->first();
        $digest = DashboardDigest::forUser($user);
        $cards = [...$atAlert, ...$drops];
        $headlines = HeadlinePrice::forProducts($cards);
        $verdicts = PriceVerdicts::forProducts($cards, $headlines);
        $card = static fn (Product $product): ProductCard => ProductPresenter::card($product, $headlines[$product->id], $verdicts[$product->id] ?? null, compare: false);

        return [
            'trips' => self::trips($digest),
            'atAlert' => self::list($atAlert, $card),
            'drops' => self::list($drops, static fn (Product $product): array => [...(array) $card($product), 'droppedAgo' => $product->last_notified_at?->diffForHumans()]),
            'recent' => self::list($recent, self::recent(...)),
            // One nudge for an account that never compared two shops. It disappears by itself.
            'addSecondShopTo' => $newest instanceof Product && ! $products->comparesShops() ? $newest->id : null,
            'worthALook' => self::worthALook($digest),
        ];
    }

    /**
     * A product in a row or a tile: its name and a small picture.
     *
     * @return array{id: string, title: string, image: string|null}
     */
    public static function tile(Product $product): array
    {
        return ['id' => $product->id, 'title' => $product->title, 'image' => ProductPresenter::thumbnail($product)];
    }

    /**
     * @template T
     *
     * @param  EloquentCollection<int, Product>  $products
     * @param  callable(Product): T  $present
     * @return list<T>
     */
    private static function list(EloquentCollection $products, callable $present): array
    {
        return array_values(array_map($present, $products->all()));
    }

    /**
     * @return array<string, mixed>
     */
    private static function recent(Product $product): array
    {
        return [
            ...self::tile($product),
            'active' => $product->active,
            'addedAgo' => $product->created_at?->diffForHumans(),
            'shopCount' => $product->shops_count,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function trips(DashboardDigest $digest): array
    {
        return array_map(static fn (array $trip): array => [
            'shop' => ShopPresenter::name($trip['host']),
            'hasStore' => $trip['hasStore'],
            'count' => $trip['count'],
            'atAlert' => $trip['atAlert'],
            'onOffer' => $trip['onOffer'],
            'products' => array_map(self::tile(...), $trip['products']),
        ], $digest->trips);
    }

    /**
     * Deals about to stop, and products DipCatch cannot follow well.
     *
     * @return list<array{key: string, kind: 'ending'|'failing'|'single', product: array{id: string, title: string, image: string|null}, note: string}>
     */
    private static function worthALook(DashboardDigest $digest): array
    {
        return [
            ...array_map(static fn (array $row): array => [
                'key' => "ending-{$row['shop']->id}",
                'kind' => 'ending',
                'product' => self::tile($row['product']),
                'note' => __('Deal at :shop ends :when', ['shop' => $row['shop']->displayName(), 'when' => $row['endsAt']->diffForHumans()]),
            ], $digest->endingSoon),
            ...array_map(static fn (array $row): array => [
                'key' => "failing-{$row['shop']->id}",
                'kind' => 'failing',
                'product' => self::tile($row['product']),
                'note' => __('DipCatch cannot read :shop right now. The page may have moved.', ['shop' => $row['shop']->displayName()]),
            ], $digest->failing),
            ...array_map(static fn (Product $product): array => [
                'key' => "single-{$product->id}",
                'kind' => 'single',
                'product' => self::tile($product),
                'note' => __('Tracked at one shop only.'),
            ], $digest->singleShop),
        ];
    }
}

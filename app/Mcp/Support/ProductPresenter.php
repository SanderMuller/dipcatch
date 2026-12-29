<?php declare(strict_types=1);

namespace App\Mcp\Support;

use App\Models\Product;
use App\Support\HeadlinePrice;
use App\Support\ShoppingList;
use Carbon\CarbonInterface;

/**
 * One shape for a product across every tool, so an assistant reading two
 * responses sees the same field names in both.
 */
final readonly class ProductPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function summary(Product $product): array
    {
        $cheapest = $product->cheapestShop;
        $bundle = $cheapest?->liveBundleOffer();
        $packs = $product->comparablePacks();
        $bestValue = $product->bestValueShop($packs);
        $headline = HeadlinePrice::of($product, $packs);

        return [
            'product_id' => self::id($product->getKey()),
            'title' => $product->title,
            'currency' => $product->currency,
            // The figure the app leads with, so an assistant states the one a
            // person sees: per unit once the shops sell different packs or the
            // person chose it, else the pack price. `best_value_unit_price`
            // below keeps the per-unit figure either way.
            'headline_price' => self::headlinePrice($headline),
            'headline_unit' => $headline->unit,
            'headline_price_basis' => self::headlineBasis($headline),
            // How much one item holds where the app reads this product per
            // item: a set of four glasses and a single one. Null elsewhere.
            'item_size' => $packs->leadingItems()?->itemSize,
            // The pack price of the shop with the smallest outlay — what the
            // shopper hands over. `best_value_*` answers the other question:
            // which shop is cheapest per kilo, litre or piece, which is the
            // basis a drop alert fires on. They are often different shops.
            'cheapest_price' => self::decimal($product->cheapest_price),
            // Resolved here rather than read back from the stored columns.
            // Those are written by a recompute, so a product answers null for
            // them until its next price check — and null reads as "this product
            // has no per-unit answer", which is a different and wrong statement.
            'best_value_shop_id' => $bestValue === null ? null : self::id($bestValue->getKey()),
            'best_value_price' => self::decimal($bestValue?->current_price),
            'best_value_unit_price' => $bestValue === null ? null : $packs->unitPriceOf($bestValue),
            'comparison_unit' => $packs->unit(),
            'cheapest_single_item_price' => $cheapest?->singleItemPrice(),
            'cheapest_bundle_quantity' => $bundle?->quantity,
            'cheapest_bundle_total_price' => $bundle?->totalPrice,
            // The loaded collection: a count query here ran once per product.
            'shop_count' => $product->shops->count(),
            // As the owner set it, in its own unit; `unit_price_target_effective`
            // is the same target in `comparison_unit`, which is what is compared.
            // Null there with a target set means the target is paused: the
            // product moved to a unit it does not convert into. A `pack`
            // target is the price of the pack at `unit_price_target_shop_id`,
            // paused while that shop cannot be bought from.
            'unit_price_target' => self::decimal($product->unit_price_target),
            'unit_price_target_unit' => $product->unit_price_target === null ? null : ($product->unit_price_target_unit ?? $packs->unit()),
            'unit_price_target_shop_id' => $product->unit_price_target_shop_id,
            'unit_price_target_effective' => self::decimal($product->effectiveUnitPriceTarget($packs)),
            'unit_price_target_suspended' => $product->isUnitTargetSuspended($packs),
            // Whether the headline price can actually be bought. Without it a
            // caller has to cross-reference `is_cheapest` against each shop's
            // stock before it can say "cheapest is X" honestly.
            'cheapest_stock' => self::stock($product->cheapestShop?->current_in_stock),
            'image_url' => $product->safeImageUrl(),
            'category' => $product->category?->value,
            'category_label' => $product->category?->label(),
            'department' => $product->category?->department()->value,
            'on_shopping_list' => $product->isOnShoppingList(),
        ];
    }

    /**
     * The list as the app shows it: one group per shop, each product under
     * the shop where it is the best buy now. The group with a null `shop`
     * holds the products no shop sells now.
     *
     * @return array<string, mixed>
     */
    public function shoppingList(ShoppingList $list): array
    {
        $groups = [];

        foreach ($list->groups as $group) {
            $items = [];

            foreach ($group['items'] as $item) {
                $headline = $item['headline'];
                $buyable = $item['shop'] !== null;

                $items[] = [
                    'product_id' => self::id($item['product']->getKey()),
                    'title' => $item['product']->title,
                    'currency' => $headline->currency(),
                    // No price without a shop that sells it now: the headline
                    // would fall back to a last price nobody can pay.
                    'headline_price' => ! $buyable ? null : self::headlinePrice($headline),
                    'headline_unit' => $buyable ? $headline->unit : null,
                    'headline_price_basis' => ! $buyable ? null : self::headlineBasis($headline),
                    'crossed_off' => $item['crossedOff'],
                ];
            }

            $groups[] = [
                'shop' => $group['shop']?->host,
                'open_count' => $group['open'],
                'items' => $items,
            ];
        }

        return [
            'open_count' => $list->openCount,
            'crossed_off_count' => $list->crossedOffCount,
            'groups' => $groups,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function shops(Product $product): array
    {
        $rows = [];
        $packs = $product->comparablePacks();
        // The same live answer the summary reports. Reading the stored column
        // here instead left every row flagged false while the header named a
        // winner, so one payload disagreed with itself.
        $bestValueId = $product->bestValueShop($packs)?->getKey();

        foreach ($product->shops as $shop) {
            $pack = $packs->for($shop);
            $host = parse_url($shop->url, PHP_URL_HOST);
            $checked = $shop->last_checked_at;

            $rows[] = [
                'shop_id' => self::id($shop->getKey()),
                'host' => is_string($host) ? $host : null,
                'url' => $shop->url,
                'price' => self::decimal($shop->current_price),
                'single_item_price' => $shop->singleItemPrice(),
                'bundle_quantity' => $shop->liveBundleOffer()?->quantity,
                'bundle_total_price' => $shop->liveBundleOffer()?->totalPrice,
                'in_stock' => $shop->current_in_stock,
                'stock' => self::stock($shop->current_in_stock),
                'pack_quantity' => $shop->pack_quantity === null ? null : (float) $shop->pack_quantity,
                'pack_unit' => $shop->pack_unit,
                // The size the owner stated for a page that states none;
                // `pack_size_provenance` is `owner` while it is the one compared.
                'owner_pack_quantity' => $shop->owner_pack_quantity === null ? null : (float) $shop->owner_pack_quantity,
                'owner_pack_unit' => $shop->owner_pack_unit,
                // Which shops can supply a picture, so a caller choosing one
                // for set_image can see the choice rather than guess at it.
                'has_image' => $shop->safeImageUrl() !== null,
                // Which reader produced this price. Some hosts have two, and
                // they do not see the same things: the AH API carries the
                // bonus mechanics, the daily dataset carries none of them. A
                // shop quietly read from the dataset shows a plausible price
                // with no promotion on it, and nothing about the row says so.
                'read_by' => $shop->adapter_key,
                // What this shop's pack resolves to for *this* product, and
                // where the number came from. `excluded_reason` is the whole
                // point: a shop with no unit price is never silently absent
                // from the comparison, it says which fact is missing.
                'comparable_quantity' => $pack?->size?->quantity,
                'comparable_unit' => $pack?->size?->unit,
                'pack_size_provenance' => $pack?->provenance?->value,
                'unit_price' => $packs->unitPriceOf($shop),
                // Set while the shops sell one item in different counts.
                'item_count' => $packs->itemCountFor($shop),
                'item_price' => $packs->items()?->priceFor($shop),
                'excluded_reason' => $pack?->reason(),
                // Not a pack exclusion: that one keeps a shop competing for
                // the lowest price. This one bars it from both answers,
                // because the number is not a price anyone pays.
                'not_a_consumer_price' => $shop->notAConsumerPriceReason(),
                // A link rather than a tracked price. Never in either answer,
                // and retried weekly — see ShopKind.
                'kind' => $shop->kind->value,
                'link_note' => $shop->linkNote(),
                'is_cheapest' => $shop->getKey() === $product->cheapest_shop_id,
                'is_best_value' => $bestValueId !== null && $shop->getKey() === $bestValueId,
                'last_checked_at' => $checked instanceof CarbonInterface ? $checked->toIso8601String() : null,
            ];
        }

        return $rows;
    }

    /**
     * `in_stock` is nullable, and a reader that treats null as false would
     * be as wrong as one that treats it as true. This says which it is.
     */
    private static function stock(?bool $inStock): string
    {
        return match ($inStock) {
            true => 'in_stock',
            false => 'out_of_stock',
            null => 'unknown',
        };
    }

    /**
     * Model keys are UUID strings here, but `getKey()` is typed mixed.
     */
    private static function id(mixed $key): string
    {
        return is_scalar($key) ? (string) $key : '';
    }

    /**
     * Decimal columns come back as strings or numerics depending on the
     * driver; every price in this codebase travels as a decimal string.
     */
    /** The figure the app leads with: per item, per unit, or the pack price. */
    private static function headlinePrice(HeadlinePrice $headline): ?string
    {
        if ($headline->leadsWithItems() && $headline->shop !== null) {
            return $headline->packs->items()?->priceFor($headline->shop);
        }

        return $headline->isPerUnit() ? $headline->unitPrice() : $headline->packPrice();
    }

    /** "item", "unit" or "pack", for {@see HeadlinePrice()}. */
    private static function headlineBasis(HeadlinePrice $headline): string
    {
        return match (true) {
            $headline->leadsWithItems() => 'item',
            $headline->isPerUnit() => 'unit',
            default => 'pack',
        };
    }

    private static function decimal(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Product $product): array
    {
        return [
            ...$this->summary($product),
            'shops' => $this->shops($product),
        ];
    }
}

<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Http\Web\Data\CardDetails;
use App\Http\Web\Data\CardDetailsShop;
use App\Models\Product;
use App\Models\Shop;
use App\Support\DutchDate;
use App\Support\HeadlinePrice;
use App\Support\MoneyFormatter;
use App\Support\PackLine;
use App\Support\PromotionLabel;
use App\Support\UnitWord;

/**
 * The hover panel of one product card.
 */
final class CardDetailsPresenter
{
    /**
     * What the card has no room for, on hover: the discount in full and every
     * shop with its price per unit, its pack and its stock.
     */
    public static function of(Product $product, HeadlinePrice $headline): CardDetails
    {
        $packs = $headline->packs;

        return new CardDetails(
            title: $product->title,
            image: ProductPresenter::thumbnail($product),
            headline: $headline->text() . ($headline->shop instanceof Shop ? ' · ' . $headline->shop->displayName() : ''),
            drop: self::dropInFull($product),
            deals: self::deals($product, $headline, PromotionLabel::runningDeal(...)),
            // Announced but not started: never today's price, so not a discount now.
            upcoming: self::deals($product, $headline, PromotionLabel::upcomingDeal(...)),
            shops: array_values(ProductPresenter::rankedShops($product, $headline)->map(static function (Shop $shop) use ($headline, $packs): CardDetailsShop {
                $unitPrice = $headline->isComparable($shop) ? $packs->unitPriceOf($shop) : null;
                $readAt = $shop->priceReadAt();

                $name = ShopPresenter::name($shop->host);
                ['stock' => $stock, 'stockText' => $stockText] = ShopPresenter::stock($shop);

                return new CardDetailsShop(
                    host: $name->host,
                    name: $name->name,
                    favicon: $name->favicon,
                    isHeadline: $shop->is($headline->shop),
                    isBestValue: $shop->is($headline->shop) && $headline->isPerUnit(),
                    stock: $stock,
                    stockText: $stockText,
                    readAgo: $readAt?->diffForHumans(short: true),
                    linkOnly: $shop->isReference(),
                    unitPrice: $unitPrice === null ? null : $headline->figureFor($shop, $unitPrice),
                    pack: PackLine::format($shop->current_price === null ? null : (string) $shop->current_price, $shop->currency, $packs->for($shop)->size ?? $shop->packSize()),
                );
            })->all()),
        );
    }

    /**
     * @param  callable(?Shop): ?string  $label
     * @return list<array{shop: string, text: string}>
     */
    private static function deals(Product $product, HeadlinePrice $headline, callable $label): array
    {
        $deals = [];

        foreach ($product->shops->sortBy(static fn (Shop $shop): int => $shop->is($headline->shop) ? 0 : 1) as $shop) {
            $text = $shop->active ? $label($shop) : null;

            if ($text !== null) {
                $deals[] = ['shop' => $shop->displayName(), 'text' => $text];
            }
        }

        return $deals;
    }

    /**
     * How much, measured on what, and since when.
     *
     * @return array{percent: int, title: string, since: string, was: string|null, now: string|null, sentence: string|null}|null
     */
    private static function dropInFull(Product $product): ?array
    {
        $percent = $product->activeDropPercent();
        $drop = $percent > 0 ? $product->activeDrop() : null;

        if ($drop === null) {
            return null;
        }

        $unit = $drop->comparison_unit;
        $perUnit = static fn (?string $amount): ?string => $amount === null ? null : MoneyFormatter::unitPrice($amount, $drop->currency) . ' ' . UnitWord::labelFor($unit);
        $hasUnitReference = $unit !== null && $drop->reference_unit_price !== null;

        return [
            'percent' => $percent,
            'title' => $unit === null ? __('Down on the pack price') : __('Down :unit', ['unit' => UnitWord::forCode($unit)]),
            'since' => __('since :date', ['date' => $drop->fired_at?->toImmutable()->setTimezone(DutchDate::ZONE)->format('j M')]),
            'was' => $hasUnitReference ? $perUnit((string) $drop->reference_unit_price) : null,
            // The figure the percentage was measured against; none when it is unknown.
            'now' => $hasUnitReference ? $perUnit($product->dropBasisPrice($unit)) : null,
            'sentence' => $hasUnitReference || $drop->reference_price === null ? null : (string) __('Was :was a pack, now :now', [
                'was' => MoneyFormatter::format((string) $drop->reference_price, $drop->currency),
                'now' => MoneyFormatter::format($product->cheapest_price === null ? null : (string) $product->cheapest_price, $drop->currency),
            ]),
        ];
    }
}

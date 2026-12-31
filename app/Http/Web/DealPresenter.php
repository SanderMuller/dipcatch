<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Enums\PackProvenance;
use App\Http\Web\Data\ShopDeal;
use App\Models\Shop;
use App\PriceAdapters\BundleOffer;
use App\PriceAdapters\PromotionWindow;
use App\Support\BundlePriceLabel;
use App\Support\ComparablePacks;
use App\Support\DiscountCheck;
use App\Support\MoneyFormatter;
use App\Support\PromotionLabel;

/**
 * The deal box of a shop: a bundle, a promotion window and the check of a
 * claimed regular price.
 */
final class DealPresenter
{
    /**
     * Null when the shop states no deal. `$showSource` quotes the shop's
     * page. `$packs` adds the price per unit of an announced bundle,
     * comparable with the other rows.
     */
    public static function of(Shop $shop, bool $showSource = true, ?DiscountCheck $beforeDiscount = null, ?ComparablePacks $packs = null): ?ShopDeal
    {
        $window = $shop->promotionWindow();

        if ($window?->hasNotStarted() === true) {
            return new ShopDeal(
                upcoming: self::upcoming($shop, $window, $packs),
                bundle: null,
                deadline: null,
                source: null,
                check: self::check($beforeDiscount),
            );
        }

        $bundle = $shop->liveBundleOffer();

        if ($bundle === null && $window === null && $beforeDiscount === null) {
            return null;
        }

        $deadline = PromotionLabel::short($shop);

        return new ShopDeal(
            upcoming: null,
            bundle: $bundle === null ? null : [
                'terms' => BundlePriceLabel::condition($bundle, $shop->currency),
                'regular' => self::singlePrice($shop),
            ],
            deadline: $showSource ? null : $deadline,
            source: $showSource && $window !== null ? [
                // A bare amount is a reader's own label, not the shop page's words.
                'quote' => is_numeric($window->label) ? null : $window->label,
                'deadline' => $deadline,
            ] : null,
            check: self::check($beforeDiscount),
        );
    }

    /**
     * Announced, not running: what it gives, at which shop and when, so it
     * cannot be read as today's price.
     *
     * @return array{terms: string|null, at: string, unitPrice: array{text: string, estimated: bool}|null, untilThen: string|null, period: string}
     */
    private static function upcoming(Shop $shop, PromotionWindow $window, ?ComparablePacks $packs): array
    {
        $bundle = $shop->bundleOffer();
        $single = $bundle === null ? null : self::singlePrice($shop);

        return [
            'terms' => PromotionLabel::upcomingTerms($shop),
            'at' => __('at :host', ['host' => $shop->displayName()]),
            'unitPrice' => $bundle === null ? null : self::announcedUnitPrice($shop, $bundle, $packs),
            // Until the deal starts this is what a shopper pays.
            'untilThen' => $single === null ? null : (string) __('Until then: :price each', ['price' => $single]),
            'period' => PromotionLabel::period($window),
        ];
    }

    /**
     * An announced bundle per unit, beside the rows it will compete with. Only
     * where the row leads with a price per unit, so both read alike.
     *
     * @return array{text: string, estimated: bool}|null
     */
    private static function announcedUnitPrice(Shop $shop, BundleOffer $bundle, ?ComparablePacks $packs): ?array
    {
        $pack = $packs?->leadingItems() === null ? $packs?->for($shop) : null;

        if ($pack === null || $pack->isExcluded()) {
            return null;
        }

        $unitPrice = $pack->unitPriceFor(bcdiv($bundle->totalPrice, (string) $bundle->quantity, 4));

        return $unitPrice === null ? null : [
            'text' => __('In the deal: :price', ['price' => MoneyFormatter::unitPrice($unitPrice, $shop->currency) . ' ' . $pack->size?->label()]),
            // The same marker as the row: a size taken from the other shops is an estimate.
            'estimated' => in_array($pack->provenance, [PackProvenance::Inferred, PackProvenance::Converted], strict: true),
        ];
    }

    private static function singlePrice(Shop $shop): ?string
    {
        $single = $shop->singleItemPrice();

        return $single === null ? null : MoneyFormatter::format($single, $shop->currency);
    }

    private static function check(?DiscountCheck $check): ?string
    {
        if ($check === null) {
            return null;
        }

        $line = __('Shop says it was :claimed. Lowest here in the 30 days before: :lowest.', [
            'claimed' => MoneyFormatter::format($check->claimedRegularPrice, $check->currency),
            'lowest' => MoneyFormatter::format($check->lowestBefore, $check->currency),
        ]);

        return is_string($line) ? $line : null;
    }
}

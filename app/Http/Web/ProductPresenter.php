<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Models\Product;
use App\Models\Shop;
use App\Support\HeadlinePrice;
use App\Support\ImageUrl;
use App\Support\MoneyFormatter;
use App\Support\PackLine;
use App\Support\PromotionLabel;
use App\Support\ShopPriceVerdict;
use App\Support\UnitWord;
use Illuminate\Support\Collection;

/**
 * A product as the web app's pages show it: the figures already in words, so
 * no page works out a price of its own.
 */
final class ProductPresenter
{
    /** How many shops a card lists. */
    private const int CARD_SHOPS = 3;

    /**
     * A small copy of the picture, for a tile of 64 px at most. The stored
     * value is scraped markup or user input, so only a safe URL goes out.
     */
    public static function thumbnail(Product $product): ?string
    {
        $url = $product->safeImageUrl();

        return $url === null ? null : ImageUrl::thumbnail($url);
    }

    /**
     * One product card. Needs `shops`, `cheapestShop` and
     * `latestPriceDropEvent` loaded, or a list queries once per card.
     *
     * `$compare` lists the shops and notes the lowest pack price. The
     * dashboard turns it off: its cards answer what is cheap now and where.
     *
     * @return array<string, mixed>
     */
    public static function card(Product $product, HeadlinePrice $headline, ?ShopPriceVerdict $verdict = null, bool $compare = true): array
    {
        $shop = $headline->shop;
        // The dashboard's deal box states a bundle itself, so there the line
        // covers the rest.
        $deal = $compare || $shop?->liveBundleOffer() === null ? PromotionLabel::runningDeal($shop) : null;

        return [
            'id' => $product->id,
            'title' => $product->title,
            'image' => $product->safeImageUrl(),
            'active' => $product->active,
            'atTarget' => $product->active && $product->isAtTarget(),
            'onList' => $product->isOnShoppingList(),
            'category' => $product->category?->label(),
            'price' => HeadlinePresenter::price($product, $headline),
            'verdict' => ShopPresenter::verdict($verdict),
            // Under a pack price, what it comes to per kilo, litre or piece.
            'unitLine' => $headline->isPerUnit() ? null : self::unitLine($product, $headline),
            // The pack behind a per-unit figure.
            'pack' => $headline->isPerUnit() ? ShopPresenter::packLine($headline->packLine()) : null,
            'regularUnitPrice' => self::regularUnitPrice($headline),
            'deal' => $deal,
            'lowest' => $compare ? self::lowest($headline) : null,
            'shops' => $compare ? self::cardShops($product, $headline) : [],
            'moreShops' => $compare ? max(0, $product->shops->count() - self::CARD_SHOPS) : 0,
            'bestShop' => $compare || ! $shop instanceof Shop ? null : [
                'shop' => ShopPresenter::link($shop),
                // The deal line or the deal box states any deadline, once.
                'deal' => $deal === null ? DealPresenter::of($shop, showSource: false) : null,
                'deadline' => $shop->liveBundleOffer() !== null || $shop->promotionWindow() !== null ? null : PromotionLabel::short($shop),
            ],
        ];
    }

    private static function unitLine(Product $product, HeadlinePrice $headline): ?string
    {
        $line = $headline->unitLine();

        if ($line === null) {
            return null;
        }

        // A drop measured per unit states its old figure here, in its own
        // unit: its old pack price may be another pack's.
        $drop = $product->activeDropPercent() > 0 ? $product->activeDrop() : null;

        if ($drop?->comparison_unit === null || $drop->comparison_unit !== $headline->packs->unit() || $drop->reference_unit_price === null) {
            return $line;
        }

        return $line . ' · ' . __('was :price', [
            'price' => MoneyFormatter::unitPrice((string) $drop->reference_unit_price, $drop->currency) . ' ' . UnitWord::labelFor($drop->comparison_unit),
        ]);
    }

    /** During a bundle, the regular price per unit. */
    public static function regularUnitPrice(HeadlinePrice $headline): ?string
    {
        $regular = $headline->regularUnitPrice();

        return $regular === null ? null : MoneyFormatter::unitPrice($regular, $headline->currency()) . ' ' . UnitWord::labelFor($headline->unit);
    }

    /**
     * @return array{text: string, deal: ?string}|null
     */
    private static function lowest(HeadlinePrice $headline): ?array
    {
        $lowest = $headline->lowestShop;

        return $lowest === null ? null : [
            'text' => __('Lowest price :line at :host', [
                'line' => PackLine::format($lowest->current_price === null ? null : (string) $lowest->current_price, $lowest->currency, $headline->packLine($lowest)?->size),
                'host' => $lowest->displayName(),
            ]),
            'deal' => PromotionLabel::runningDeal($lowest),
        ];
    }

    /**
     * The shop behind the card's figure first, then the shops that can be
     * bought from by price per unit, then everything else by pack price, so
     * the best value never falls off the short list and a sold-out or
     * trade-only row never outranks a live one.
     *
     * @return list<array<string, mixed>>
     */
    private static function cardShops(Product $product, HeadlinePrice $headline): array
    {
        return array_values(self::rankedShops($product, $headline, headlineFirst: true)
            ->take(self::CARD_SHOPS)
            ->map(static function (Shop $shop) use ($headline): array {
                $isBest = $shop->is($headline->shop);
                $unitPrice = $headline->isComparable($shop) ? $headline->packs->unitPriceOf($shop) : null;

                return [
                    'shop' => ShopPresenter::link($shop),
                    'isBest' => $isBest,
                    // The bundle line above the shops already states the best shop's deadline.
                    'deadline' => $isBest && $shop->liveBundleOffer() !== null ? null : PromotionLabel::short($shop),
                    'unitPrice' => $unitPrice === null ? null : $headline->figureFor($shop, $unitPrice),
                    'price' => ShopPresenter::price($shop),
                ];
            })
            ->all());
    }

    /**
     * @return Collection<int, Shop>
     */
    public static function rankedShops(Product $product, HeadlinePrice $headline, bool $headlineFirst = false): Collection
    {
        return $product->shops->toBase()->sortBy(static function (Shop $shop) use ($headline, $headlineFirst): array {
            $comparable = $headline->isComparable($shop);

            return [
                $headlineFirst && $shop->is($headline->shop) ? 0 : 1,
                $comparable ? 0 : 1,
                ($comparable ? $headline->packs->unitPriceValueOf($shop) : null) ?? ($shop->current_price === null ? PHP_FLOAT_MAX : (float) $shop->current_price),
            ];
        });
    }
}

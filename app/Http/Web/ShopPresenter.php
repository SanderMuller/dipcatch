<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Enums\PackProvenance;
use App\Models\Shop;
use App\Models\User;
use App\Support\AffiliateLink;
use App\Support\ComparablePacks;
use App\Support\Favicon;
use App\Support\MoneyFormatter;
use App\Support\PackLine;
use App\Support\PackSize;
use App\Support\ShopNames;
use App\Support\ShopPriceVerdict;
use App\Support\UnitWord;
use Illuminate\Support\Facades\Config;

/**
 * A shop as the web app's pages show it. `resources/js/types/shop.ts` has the
 * shapes.
 */
final class ShopPresenter
{
    /**
     * @return array{host: string, name: string, favicon: string}
     */
    public static function name(string $host): array
    {
        return ['host' => $host, 'name' => ShopNames::label($host), 'favicon' => Favicon::url($host)];
    }

    /**
     * The shop by its name, linking out to the page that sells the product.
     *
     * @return array{host: string, name: string, favicon: string, href: string, rel: string}
     */
    public static function link(Shop $shop): array
    {
        return self::linkTo($shop->host, $shop->url);
    }

    /**
     * @return array{host: string, name: string, favicon: string, href: string, rel: string}
     */
    public static function linkTo(string $host, string $url): array
    {
        return [...self::name($host), 'href' => AffiliateLink::for($url), 'rel' => AffiliateLink::rel($url)];
    }

    /**
     * Pack money only: a price per unit comes from the product's comparison,
     * {@see self::unitPrice()}. Null for a link: nothing was ever read there.
     *
     * @return array{text: string, regular: ?string}|null
     */
    public static function price(?Shop $shop, ?string $fallback = null, string $currency = 'EUR'): ?array
    {
        if ($shop?->isReference() === true) {
            return null;
        }

        $amount = $shop->current_price ?? $fallback;
        $currency = $shop->currency ?? $currency;
        $regular = $shop?->liveBundleOffer() === null ? null : $shop->singleItemPrice();

        return [
            'text' => MoneyFormatter::format($amount === null ? null : (string) $amount, $currency),
            'regular' => $regular === null ? null : MoneyFormatter::format($regular, $currency),
        ];
    }

    /**
     * What this shop costs per kilo, litre or piece for this product, or the
     * one reason it takes no part in that comparison. A shop is never silently
     * absent: it says which fact is missing.
     *
     * @return array{kind: 'note'|'warning'|'figure', text: string, badge: ?array{label: string, hint: string, test: ?string}}|null
     */
    public static function unitPrice(Shop $shop, ?ComparablePacks $packs): ?array
    {
        $note = static fn (?string $text, string $kind = 'note'): ?array => $text === null ? null : ['kind' => $kind, 'text' => $text, 'badge' => null];

        // Ahead of everything: this shop holds no price at all.
        if ($shop->isReference()) {
            return $note($shop->linkNote());
        }

        // Ahead of every pack reason: this shop is out of both answers.
        $notAConsumerPrice = $shop->notAConsumerPriceReason();

        if ($notAConsumerPrice !== null) {
            return $note($notAConsumerPrice, 'warning');
        }

        if ($packs === null || ! $packs->hasComparisonUnit()) {
            return null;
        }

        $pack = $packs->for($shop);

        if ($pack?->isExcluded() === true) {
            return $note($pack->reason());
        }

        $unitPrice = $packs->unitPriceOf($shop);

        if ($unitPrice === null) {
            return null;
        }

        // Where the price per item leads, it is the figure this row shows.
        $itemPrice = $packs->leadingItems()?->priceFor($shop);

        return [
            'kind' => 'figure',
            'text' => $itemPrice !== null
                ? MoneyFormatter::each($itemPrice, $shop->currency)
                : MoneyFormatter::unitPrice($unitPrice, $shop->currency) . ' ' . $pack?->size?->label(),
            'badge' => self::sizeBadge($shop, $pack?->provenance),
        ];
    }

    /**
     * Where the size of the pack comes from, when the page does not state it.
     *
     * @return array{label: string, hint: string, test: ?string}|null
     */
    private static function sizeBadge(Shop $shop, ?PackProvenance $provenance): ?array
    {
        return match ($provenance) {
            PackProvenance::Inferred => [
                'label' => __('estimated'),
                'hint' => __('No pack size on this page. Taken from the other shops on this product, which all agree.'),
                'test' => null,
            ],
            PackProvenance::Converted => [
                'label' => __('estimated'),
                'hint' => __('This page gives the pack as :size. Estimated from what one item weighs at the other shops, which all agree.', ['size' => $shop->packSize() === null ? '' : UnitWord::pack($shop->packSize())]),
                'test' => 'pack-converted',
            ],
            PackProvenance::Owner => [
                'label' => __('your size'),
                'hint' => __('No pack size on this page. You said how much is in the pack you buy here.'),
                'test' => 'pack-owner-size',
            ],
            PackProvenance::Confirmed => [
                'label' => __('size checked by AI'),
                'hint' => __('No pack size on this page. The AI check read the page as the size the other shops state.'),
                'test' => 'pack-checked-by-ai',
            ],
            default => null,
        };
    }

    /**
     * `€21.99 for 800 pieces`, with what qualifies it.
     *
     * @return array{text: string, estimated: bool, aside: ?string, bundle: ?string}|null
     */
    public static function packLine(?PackLine $line): ?array
    {
        return $line === null ? null : [
            'text' => $line->priceAndSize(),
            'estimated' => $line->estimated,
            'aside' => $line->aside,
            'bundle' => $line->bundle,
        ];
    }

    /**
     * Null without a verdict: a new shop must not look broken.
     *
     * @return array{label: string, color: string, icon: string, range: ?string, lowestIn90Days: bool}|null
     */
    public static function verdict(?ShopPriceVerdict $verdict): ?array
    {
        return $verdict === null ? null : [
            'label' => $verdict->verdict->label(),
            'color' => $verdict->verdict->color(),
            'icon' => $verdict->verdict->icon(),
            'range' => $verdict->usualRange(),
            'lowestIn90Days' => $verdict->lowestIn90Days,
        ];
    }

    /**
     * How old the price is, and whether it is still being read. An attempt
     * that failed moves `last_checked_at` too, so this reads the last price.
     *
     * @return array{state: 'never'|'failing'|'fresh', text: string, hint: ?string}
     */
    public static function freshness(Shop $shop, ?User $viewer): array
    {
        $readAt = $shop->priceReadAt();

        if ($readAt === null) {
            return ['state' => 'never', 'text' => __('never read'), 'hint' => null];
        }

        if ($shop->readsAreFailing()) {
            return [
                'state' => 'failing',
                'text' => __('read :ago, failing since', ['ago' => $readAt->diffForHumans()]),
                'hint' => __('DipCatch has not been able to read this shop since then, so the price is as old as that.'),
            ];
        }

        return [
            'state' => 'fresh',
            'text' => $readAt->diffForHumans(),
            'hint' => __('Price last read :date.', ['date' => $readAt->setTimezone($viewer->timezone ?? Config::string('app.timezone'))->format('j M Y, H:i')]),
        ];
    }

    /**
     * @return array{stock: 'in'|'out'|'unknown', stockText: string}
     */
    public static function stock(Shop $shop): array
    {
        if (! $shop->active) {
            return ['stock' => 'unknown', 'stockText' => __('Not readable')];
        }

        return self::lastReadStock($shop);
    }

    /**
     * What was last read, also for a shop DipCatch stopped reading.
     *
     * @return array{stock: 'in'|'out'|'unknown', stockText: string}
     */
    public static function lastReadStock(Shop $shop): array
    {
        return match ($shop->current_in_stock) {
            true => ['stock' => 'in', 'stockText' => __('In stock')],
            false => ['stock' => 'out', 'stockText' => __('Out of stock')],
            null => ['stock' => 'unknown', 'stockText' => __('Stock unknown')],
        };
    }

    /** "€6.98 /kg"; null for a page that states no size. */
    public static function unitPriceOf(?PackSize $size, string $price, string $currency): ?string
    {
        $unitPrice = $size?->unitPriceFor($price);

        return $unitPrice === null || $size === null ? null : MoneyFormatter::unitPrice($unitPrice, $currency) . ' ' . $size->label();
    }
}

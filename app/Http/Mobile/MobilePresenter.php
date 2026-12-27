<?php declare(strict_types=1);

namespace App\Http\Mobile;

use App\Billing\HistoryWindow;
use App\Enums\PackExclusion;
use App\Enums\ShopHealth;
use App\Http\Requests\Mobile\SetAlertRequest;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Services\ProductSearch\NameSearchResult;
use App\Support\AffiliateLink;
use App\Support\AlertRules;
use App\Support\ComparablePacks;
use App\Support\HeadlinePrice;
use App\Support\ImageUrl;
use App\Support\ItemPricing;
use App\Support\MoneyFormatter;
use App\Support\PackLine;
use App\Support\ShopNames;
use App\Support\UnitTargetConversion;
use App\Support\UnitWord;
use Illuminate\Support\Facades\Config;

/**
 * The shapes the DipCatch app reads. Installed versions keep reading them, so
 * a field may be added but never renamed, removed or given another meaning.
 */
final class MobilePresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function account(User $user): array
    {
        $entitlements = $user->entitlements();

        return [
            'name' => $user->name,
            'email' => $user->email,
            'timezone' => $user->timezone,
            'plan' => $user->plan()->value,
            'store_alerts' => $user->notify_via_filament,
            'limits' => [
                'products_used' => $user->products()->count(),
                'products_max' => $entitlements->maxProducts(),
                'shops_per_product' => $entitlements->maxShopsPerProduct(),
            ],
            'history_ranges' => self::historyRanges($entitlements->historyDays()),
            'support_email' => self::supportEmail(),
            'billing' => MobileBilling::of($user),
        ];
    }

    /** Where the app sends a question. Null hides its "Help" button. */
    private static function supportEmail(): ?string
    {
        $address = Config::get('site.contact_email');

        return is_string($address) && $address !== '' ? $address : null;
    }

    /**
     * One row of the product list. Needs `shops`, `cheapestShop` and
     * `latestPriceDropEvent` loaded, or a list queries once per product.
     *
     * @return array<string, mixed>
     */
    public static function product(Product $product): array
    {
        return self::summary($product, HeadlinePrice::of($product));
    }

    /**
     * @return array<string, mixed>
     */
    public static function productDetail(Product $product): array
    {
        $headline = HeadlinePrice::of($product);

        return [
            ...self::summary($product, $headline),
            'shops' => self::shops($product, $headline),
            'alert' => [
                'rules' => array_map(static fn (array $rule): array => [
                    'text' => $rule['value'],
                    'is_target' => $rule['below'],
                    'note' => $rule['pack'] ?? null,
                ], AlertRules::of($product)),
                'form' => self::alertForm($product, $headline->packs),
            ],
        ];
    }

    /**
     * @param  array{rows: list<array<string, mixed>>, currency: string, unit: ?string, ...}  $chart
     * @return array<string, mixed>
     */
    public static function history(array $chart, string $range): array
    {
        $currency = $chart['currency'];
        $unit = $chart['unit'];
        $perItem = $unit === ItemPricing::UNIT;
        $unitLabel = $perItem ? UnitWord::forCode($unit) : UnitWord::labelFor($unit);
        $text = static fn (mixed $value): ?string => is_scalar($value) ? (string) $value : null;

        return [
            'range' => $range,
            'currency' => $currency,
            'unit' => $unit,
            'unit_label' => $unit === null ? null : $unitLabel,
            'rows' => array_map(static function (array $row) use ($currency, $perItem, $unitLabel, $text): array {
                $price = $text($row['price'] ?? null);
                $unitPrice = $text($row['unit'] ?? null);
                $shop = $text($row['shop'] ?? null);
                $unitShop = $text($row['unitShop'] ?? null);

                return [
                    'at' => $row['date'] ?? null,
                    'price' => $row['price'] ?? null,
                    'price_text' => $price === null ? null : MoneyFormatter::format($price, $currency),
                    'unit_price' => $row['unit'] ?? null,
                    'unit_price_text' => match (true) {
                        $unitPrice === null => null,
                        $perItem => MoneyFormatter::each($unitPrice, $currency),
                        default => MoneyFormatter::unitPrice($unitPrice, $currency) . ' ' . $unitLabel,
                    },
                    // The lowest pack price and the best price per unit can be at two shops.
                    'shop' => $shop === null ? null : ShopNames::label($shop),
                    'unit_shop' => $unitShop === null ? null : ShopNames::label($unitShop),
                    'bundle_text' => $row['bundle'] ?? null,
                    'alerted' => isset($row['notified']),
                ];
            }, $chart['rows']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function searchResult(NameSearchResult $result): array
    {
        $photo = ImageUrl::safe($result->photoUrl);

        return [
            'source' => $result->source->value,
            'title' => $result->title,
            'shop' => $result->shopLabel,
            'host' => $result->host,
            'url' => $result->url,
            // Every source of a name search is Dutch, so euros.
            'price_text' => $result->price === null ? null : MoneyFormatter::format($result->price, 'EUR'),
            'pack_text' => $result->packSize === '' ? null : $result->packSize,
            'image_url' => $photo === null ? null : ImageUrl::thumbnail($photo),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function summary(Product $product, HeadlinePrice $headline): array
    {
        $shop = $headline->buyableShop();

        return [
            'id' => $product->id,
            'title' => $product->title,
            'image_url' => $product->safeImageUrl(),
            'currency' => $headline->currency(),
            'price_text' => $headline->text(),
            'price_note' => self::priceNote($headline),
            // With its id: two shops of a product can have one name and host.
            'best_shop' => $shop instanceof Shop ? ['id' => $shop->id, 'name' => $shop->displayName(), 'host' => $shop->host] : null,
            'in_stock' => self::inStock($product, $shop),
            'drop_percent' => self::positive($product->activeDropPercent()),
            'below_regular_percent' => $headline->belowRegularPercent(),
            'shop_count' => $product->shops->count(),
            'paused' => ! $product->active,
            'on_shopping_list' => $product->isOnShoppingList(),
            'has_target' => $product->unit_price_target !== null,
            'updated_at' => $product->updated_at?->toIso8601ZuluString(),
        ];
    }

    /** The pack under a price per unit, or the price per unit under a pack's. */
    public static function priceNote(HeadlinePrice $headline): ?string
    {
        return $headline->isPerUnit() ? $headline->packLine()?->text() : $headline->unitLine();
    }

    /**
     * @return array{name: string, host: string}|null
     */
    public static function shopName(?Shop $shop): ?array
    {
        return $shop instanceof Shop ? ['name' => $shop->displayName(), 'host' => $shop->host] : null;
    }

    /**
     * True while the product can be bought, also where a shop states no stock:
     * its price is real. False only when every shop that is still read says it
     * is sold out; null when nobody can say.
     */
    private static function inStock(Product $product, ?Shop $buyable): ?bool
    {
        if ($buyable instanceof Shop) {
            return true;
        }

        $read = $product->shops->filter(static fn (Shop $shop): bool => $shop->active && $shop->health !== ShopHealth::Dead && ! $shop->isReference());

        return $read->isNotEmpty() && $read->every(static fn (Shop $shop): bool => $shop->current_in_stock === false) ? false : null;
    }

    private static function positive(?int $percent): ?int
    {
        return $percent !== null && $percent > 0 ? $percent : null;
    }

    /**
     * In the order of the website's comparison table.
     *
     * @return list<array<string, mixed>>
     */
    private static function shops(Product $product, HeadlinePrice $headline): array
    {
        $packs = $headline->packs;
        $lowestId = $product->lowestOutlayShop()?->id;
        $ordered = $packs->tableOrder(
            $product->shops->sortBy(static fn (Shop $shop): float => $shop->current_price === null ? INF : (float) $shop->current_price)->values(),
            $product->eligibleShops(),
        );
        $rows = [];

        foreach ($ordered as $shop) {
            $line = PackLine::of($shop, $packs);

            $rows[] = [
                'id' => $shop->id,
                'name' => $shop->displayName(),
                'host' => $shop->host,
                'price_text' => $shop->current_price === null || $shop->isReference() ? null : MoneyFormatter::format((string) $shop->current_price, $shop->currency),
                'unit_price_text' => self::unitPriceText($shop, $packs),
                'pack_text' => $line->sizeText,
                'size_estimated' => $line->estimated,
                'bundle_text' => $line->bundle,
                'stock' => match ($shop->current_in_stock) {
                    true => 'in_stock',
                    false => 'out_of_stock',
                    null => 'unknown',
                },
                'is_best_value' => $headline->bestValue?->id === $shop->id,
                'is_lowest' => $lowestId === $shop->id,
                'kind' => $shop->kind->value,
                'note' => self::shopNote($shop, $packs),
                'open_url' => AffiliateLink::for($shop->url, $product->user),
                'last_checked_at' => $shop->last_checked_at?->toIso8601ZuluString(),
            ];
        }

        return $rows;
    }

    /** As the website's table: per item where that leads, else per kilo, litre or piece. */
    private static function unitPriceText(Shop $shop, ComparablePacks $packs): ?string
    {
        if ($shop->isReference() || $shop->notAConsumerPriceReason() !== null || ! $packs->hasComparisonUnit()) {
            return null;
        }

        $unitPrice = $packs->unitPriceOf($shop);

        if ($unitPrice === null) {
            return null;
        }

        $itemPrice = $packs->leadingItems()?->priceFor($shop);

        return $itemPrice === null
            ? MoneyFormatter::unitPrice($unitPrice, $shop->currency) . ' ' . UnitWord::labelFor($packs->unit())
            : MoneyFormatter::each($itemPrice, $shop->currency);
    }

    /** The one thing to know about a shop that has no price, or is outside the comparison. */
    private static function shopNote(Shop $shop, ComparablePacks $packs): ?string
    {
        $pack = $packs->hasComparisonUnit() ? $packs->for($shop) : null;

        if (! $shop->isReference() && $shop->notAConsumerPriceReason() === null && $pack?->exclusion === PackExclusion::DifferentCurrency) {
            return __('Priced in :currency', ['currency' => $shop->currency]);
        }

        $note = $shop->linkNote() ?? $shop->notAConsumerPriceReason() ?? $pack?->reason();

        return $note === null ? null : (string) __($note);
    }

    /**
     * What the app needs to offer a target: the unit to type a price in, the
     * target that is set, and the shops a pack price can be set for.
     *
     * @return array<string, mixed>
     */
    private static function alertForm(Product $product, ComparablePacks $packs): array
    {
        $target = $product->effectiveUnitPriceTarget();
        $unit = $packs->unit();
        $isPack = $product->unit_price_target_unit === UnitTargetConversion::PACK;

        return [
            'kind' => match (true) {
                $target === null => null,
                $isPack => SetAlertRequest::KIND_PACK,
                default => SetAlertRequest::KIND_UNIT,
            },
            'target' => $target,
            'target_shop_id' => $target !== null && $isPack ? $product->unit_price_target_shop_id : null,
            'unit' => $unit,
            'unit_label' => $unit === null ? null : UnitWord::labelFor($unit),
            'pack_shops' => $product->eligibleShops()->sortBy(static fn (Shop $shop): float => (float) $shop->current_price)->map(static fn (Shop $shop): array => [
                'id' => $shop->id,
                'name' => $shop->displayName(),
                'price_text' => MoneyFormatter::format((string) $shop->current_price, $shop->currency),
            ])->values()->all(),
        ];
    }

    /**
     * Every range, with the ones the plan does not include marked.
     *
     * @return list<array{key: string, label: string, available: bool}>
     */
    private static function historyRanges(?int $maxDays): array
    {
        $available = HistoryWindow::filters($maxDays);
        $ranges = [];

        foreach (HistoryWindow::filters(maxDays: null) as $key => $label) {
            $ranges[] = [
                'key' => (string) $key,
                'label' => (string) __($label),
                'available' => array_key_exists($key, $available),
            ];
        }

        return $ranges;
    }
}

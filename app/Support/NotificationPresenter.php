<?php declare(strict_types=1);

namespace App\Support;

use App\Models\Product;
use App\Models\User;
use App\Notifications\TargetPriceNotification;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What a stored alert says, for the bell on the website and the app's Alerts
 * screen.
 *
 * Payloads differ per notification type — a price drop carries `view_url`,
 * `new_price` and `host`, a billing incident carries `kind` and `body` and no
 * link at all — so this gives the common denominator and treats every other
 * key as optional.
 */
final class NotificationPresenter
{
    /**
     * The fields a row shows, defaulting anything a given notification type
     * does not carry.
     *
     * @return array{title: string, body: ?string, url: ?string, host: ?string, price: ?string, unitFigure: ?string, leadsWithUnit: bool, pack: ?string, betterValue: ?string, change: ?string, target: ?string, currency: ?string, singleItemPrice: ?string, bundleLabel: ?string, alsoCheck: ?string}
     */
    public static function present(DatabaseNotification $notification): array
    {
        /** @var array<string, mixed> $data */
        $data = $notification->data;
        $host = self::text($data, 'host');

        return [
            'title' => self::text($data, 'title') ?? __('Notification'),
            'body' => self::text($data, 'body'),
            'url' => self::text($data, 'view_url'),
            'host' => $host === null ? null : ShopNames::label($host),
            'price' => self::text($data, 'new_price'),
            ...self::unitFigures($data, leadsWithPack: $notification->type === TargetPriceNotification::class),
            'currency' => self::text($data, 'currency'),
            'singleItemPrice' => self::text($data, 'single_item_price'),
            // One label for the whole bundle line. This applies the same
            // cheaper-than test the payload was written under, so a row that
            // fails it renders no bundle line at all.
            'bundleLabel' => BundlePriceLabel::forAlert($data),
            // The shops DipCatch cannot read, named where the reader is about
            // to open a tab anyway.
            'alsoCheck' => AlsoWorthChecking::line(self::shops($data)),
        ];
    }

    /**
     * The products the listed alerts are about, for their pictures, in one
     * query. This account's own only; a deleted product has none.
     *
     * @param  Collection<int, DatabaseNotification>  $notifications
     * @return EloquentCollection<string, Product>
     */
    public static function productsFor(User $user, Collection $notifications): EloquentCollection
    {
        $ids = $notifications->map(self::productId(...))->filter()->unique()->values();

        if ($ids->isEmpty()) {
            return new EloquentCollection();
        }

        return Product::query()
            ->where('user_id', $user->id)
            ->whereKey($ids->all())
            ->get(['id', 'user_id', 'title', 'image_url'])
            ->keyBy(fn (Product $product): string => (string) $product->id);
    }

    public static function productId(DatabaseNotification $notification): ?string
    {
        $id = $notification->data['product_id'] ?? null;

        return is_string($id) && Str::isUuid($id) ? $id : null;
    }

    /**
     * The link shops a payload carried, if any — written by every alert since
     * the reference-shop change, and absent from anything sent before it.
     *
     * @param  array<string, mixed>  $data
     * @return list<array{host: string, url: string}>
     */
    private static function shops(array $data): array
    {
        $shops = $data['also_check'] ?? null;

        if (! is_array($shops)) {
            return [];
        }

        $rows = [];

        foreach ($shops as $shop) {
            if (is_array($shop) && is_string($shop['host'] ?? null) && is_string($shop['url'] ?? null)) {
                $rows[] = ['host' => $shop['host'], 'url' => $shop['url']];
            }
        }

        return $rows;
    }

    /**
     * The per-unit side of an alert, from whatever the payload stored.
     *
     * A drop names its unit price as `new_unit_price` beside `comparison_unit`;
     * a unit-target alert as `unit_price` beside `unit`, or beside the label it
     * stored before it stored the code. A target-price alert fired on a pack
     * amount, so it leads with the pack price and puts the unit price beside it.
     *
     * @param  array<string, mixed>  $data
     * @return array{unitFigure: ?string, leadsWithUnit: bool, pack: ?string, betterValue: ?string, change: ?string, target: ?string}
     */
    private static function unitFigures(array $data, bool $leadsWithPack): array
    {
        $text = static fn (string $key): ?string => is_scalar($data[$key] ?? null) && (string) $data[$key] !== '' ? (string) $data[$key] : null;
        $currency = $text('currency') ?? 'EUR';
        $unitCode = $text('comparison_unit') ?? $text('unit');
        $unitPrice = $text('new_unit_price') ?? $text('unit_price');
        $label = $unitCode === null ? $text('unit_price_label') : UnitWord::labelFor($unitCode);
        // Per item where the product read so when the alert fired.
        $itemSize = is_numeric($data['item_size'] ?? null) ? (float) $data['item_size'] : null;
        $figure = static fn (string $price): string => ItemPricing::figure($price, $currency, (string) $label, $itemSize);
        $unitFigure = $unitPrice === null || $label === null ? null : $figure($unitPrice);
        $quantity = $text('pack_quantity');
        $packUnit = $text('pack_unit');
        $size = $quantity === null || $packUnit === null ? null : PackSize::of((float) $quantity, $packUnit);
        $betterHost = $text('better_value_host');
        $betterPrice = $text('better_value_unit_price');
        $betterValue = $betterHost === null || $betterPrice === null || $label === null
            ? null
            : __('Better value: :price at :host', ['price' => $figure($betterPrice), 'host' => ShopNames::label($betterHost)]);

        $percent = Numeric::percent($data['drop_percent'] ?? null);
        $referenceUnit = $text('reference_unit_price');
        $unitWord = UnitWord::forCode($itemSize === null ? $unitCode : ItemPricing::UNIT);
        $change = $percent === null ? null : '↓ ' . $percent
            . ($unitWord === null ? '' : ' ' . $unitWord)
            . ($referenceUnit === null || $label === null ? '' : ' · ' . __('was') . ' ' . $figure($referenceUnit));
        $target = $leadsWithPack && $text('target_price') !== null
            ? __('Your target: :price', ['price' => MoneyFormatter::format($text('target_price'), $currency)])
            : null;

        return [
            'change' => $change,
            'target' => is_string($target) ? $target : null,
            'unitFigure' => $unitFigure,
            'leadsWithUnit' => $unitFigure !== null && ! $leadsWithPack,
            // A target per pack already leads with the pack's price.
            'pack' => $text('new_price') === null || $unitCode === UnitTargetConversion::PACK ? null : PackLine::format($text('new_price'), $currency, $size),
            'betterValue' => is_string($betterValue) ? $betterValue : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function text(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }
}

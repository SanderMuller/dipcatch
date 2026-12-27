<?php declare(strict_types=1);

namespace App\Http\Extension;

use App\Actions\Shops\ProbeOutcome;
use App\Actions\Tracking\MatchResult;
use App\Actions\Tracking\ShopPreview;
use App\Models\Product;
use App\Support\HeadlinePrice;
use App\Support\MoneyFormatter;
use App\Support\PackSize;

/**
 * The JSON shapes of the browser-extension API, which the app's API answers
 * with too for previews and adding. Installed versions keep reading them: add
 * a field, never rename or remove one.
 *
 * Plain values only, and no text meant for an AI client: the popup words
 * everything itself from its own translations, or from `error.message`.
 */
final readonly class ExtensionPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function product(Product $product): array
    {
        return [
            'id' => $product->id,
            'title' => $product->title,
            'image_url' => $product->safeImageUrl(),
            'currency' => $product->currency,
            // As the app and the website show it: per unit where that leads.
            'price_text' => HeadlinePrice::of($product)->text(),
            'cheapest_price' => $product->cheapest_price === null ? null : (string) $product->cheapest_price,
            'shop_count' => $product->shops()->count(),
            'url' => route('app.products.show', $product),
            // Step 2 of the add-product wizard: other shops, then alerts.
            'next_steps_url' => route('app.products.create', ['product' => $product->getKey(), 'step' => 2]),
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    public static function page(array $snapshot, ProbeOutcome $outcome, ?string $variantKey): array
    {
        return [
            'shop' => $outcome->host,
            'title' => $snapshot['title'] ?? null,
            'image_url' => $snapshot['image_url'] ?? null,
            'price' => $snapshot['price'] ?? null,
            'price_text' => self::priceText($snapshot),
            'currency' => $snapshot['currency'] ?? null,
            'variant_key' => $variantKey,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function match(MatchResult $match): array
    {
        return [
            'kind' => $match->kind->value,
            'products' => array_map(self::product(...), $match->products),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function shopNotes(ShopPreview $preview): array
    {
        return [
            'variant_picked' => $preview->variantPicked,
            'pack_size' => $preview->packSizeMismatch === null ? null : [
                'page' => self::pack($preview->packSizeMismatch->page),
                'product' => self::pack($preview->packSizeMismatch->product),
            ],
            'doubts_same_product' => $preview->doubtsSameProduct,
            'tracked_elsewhere' => $preview->trackedElsewhere,
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private static function priceText(array $snapshot): ?string
    {
        $price = $snapshot['price'] ?? null;
        $currency = $snapshot['currency'] ?? null;

        return is_numeric($price) && is_string($currency) ? MoneyFormatter::format((string) $price, $currency) : null;
    }

    /**
     * @return array{quantity: float, unit: string}|null
     */
    private static function pack(?PackSize $size): ?array
    {
        return $size === null ? null : ['quantity' => $size->quantity, 'unit' => $size->unit];
    }
}

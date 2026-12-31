<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Actions\Shops\ProbeOutcome;
use App\Actions\Shops\ShopDraft;
use App\PriceAdapters\VariantCandidate;
use App\Support\BundlePriceLabel;
use App\Support\ImageUrl;
use App\Support\MoneyFormatter;
use App\Support\PackLine;
use App\Support\PackSize;
use App\Support\UnitWord;

/**
 * What a check of a shop's page found, before anything is saved.
 * `resources/js/types/add-shop.ts` has the shapes.
 */
final class ProbePresenter
{
    /**
     * The page as `<ShopPreviewDetails>` shows it.
     *
     * @return array<string, mixed>
     */
    public static function page(ProbeOutcome $outcome, ShopDraft $draft): array
    {
        $host = (string) $outcome->host;
        $url = ImageUrl::safe($draft->url);
        $size = $draft->packSize;
        $unitPrice = ShopPresenter::unitPriceOf($size, $draft->price, $draft->currency);
        $bundle = self::bundleLabel($draft);
        // While the price above is a bundle's, the single-item price is the
        // regular one worth striking through.
        $regular = $bundle !== null && $draft->bundleOffer?->isTrackedAt($draft->price) === true ? $draft->singleItemPrice : null;

        return [
            'shop' => ShopPresenter::name($host),
            'page' => $url === null ? null : ShopPresenter::linkTo($host, $url),
            'title' => (string) $draft->title,
            'imageUrl' => ImageUrl::safe($draft->imageUrl),
            'images' => ShopDraft::imageUrls($outcome),
            'price' => MoneyFormatter::format($draft->price, $draft->currency),
            'regularPrice' => $regular === null ? null : MoneyFormatter::format($regular, $draft->currency),
            'unitPrice' => $unitPrice,
            'regularUnitPrice' => $regular === null ? null : ShopPresenter::unitPriceOf($size, $regular, $draft->currency),
            'packLine' => $unitPrice === null ? null : PackLine::format($draft->price, $draft->currency, $size),
            'size' => $size === null ? null : UnitWord::pack($size),
            'stock' => match ($draft->inStock) {
                true => 'in',
                false => 'out',
                null => 'unknown',
            },
            'variantNote' => $outcome->snapshot?->variantNote(),
            'bundleLabel' => $bundle,
            'source' => match ($draft->adapterKey) {
                'user-selector' => 'Extracted via manual selector.',
                'checkjebon' => 'Daily price via checkjebon.nl. No product image available.',
                default => null,
            },
            'variantPicked' => $outcome->pickedVariantKey !== null,
            'variantKey' => $draft->variantKey,
        ];
    }

    /**
     * Per unit first when the variant's name states a size, so a page selling
     * a small and a big pack can be compared in the list.
     *
     * @return list<array{key: string, label: string, description: string}>
     */
    public static function variants(ProbeOutcome $outcome): array
    {
        return array_map(static function (VariantCandidate $variant): array {
            $size = PackSize::resolve(packSize: null, authoritative: false, title: $variant->title);
            $parts = [
                ShopPresenter::unitPriceOf($size, $variant->price, $variant->currency),
                PackLine::format($variant->price, $variant->currency, $size),
                $variant->key,
            ];

            return [
                'key' => $variant->key,
                'label' => $variant->title,
                'description' => implode(' · ', array_filter($parts, is_string(...))),
            ];
        }, $outcome->variants);
    }

    /** What the manual selectors form says about the last try; null the first time. */
    public static function selectorMessage(?string $reason): ?string
    {
        return match ($reason) {
            'user_selector_invalid' => 'That CSS selector isn\'t valid syntax.',
            'user_selector_no_match' => 'No element on the page matches that selector.',
            'user_selector_no_price' => 'The matched element doesn\'t contain a parseable price.',
            default => null,
        };
    }

    /** The bundle in the shop's words, on the terms the shop would be saved with. */
    private static function bundleLabel(ShopDraft $draft): ?string
    {
        return $draft->bundleOffer === null
            ? null
            : BundlePriceLabel::forTerms($draft->bundleOffer, $draft->currency, $draft->singleItemPrice ?? $draft->price, $draft->promotionWindow);
    }
}

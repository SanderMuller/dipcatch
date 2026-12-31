<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Actions\Shops\ShopDraft;
use App\Actions\Shops\TrackedElsewhere;
use App\Actions\Tracking\ShopPreview;
use App\Enums\AiPromptPlace;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Services\TypeSafe\TypeSafeClient;
use App\Support\Gtin;
use App\Support\MoneyFormatter;
use App\Support\PackSize;
use App\Support\TitleDiff;
use App\Support\UnitWord;

/**
 * A page beside the product it would join: what says they are the same, and
 * what says they are not. `resources/js/types/add-shop.ts` has the shapes.
 */
final class ShopComparisonPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function of(Product $product, ShopDraft $draft, ShopPreview $preview, User $user): array
    {
        $size = $draft->packSize;
        $trackedSizes = $size === null ? [] : self::trackedSizesIn($product, $size->unit);
        $samePack = $size !== null && array_any($trackedSizes, static fn (PackSize $other): bool => $other->isSameSizeAs($size));
        $barcodeShop = self::barcodeShop($product, $draft);

        return [
            'pageTitle' => TitleDiff::marks((string) $draft->title, $product->title),
            'productTitle' => TitleDiff::marks($product->title, (string) $draft->title),
            'productImage' => ProductPresenter::thumbnail($product),
            'productShops' => array_values($product->shops->map(static function (Shop $shop): string {
                $pack = $shop->packSize();

                return $pack === null ? $shop->displayName() : $shop->displayName() . ' · ' . UnitWord::pack($pack);
            })->all()),
            'alreadyTracked' => TrackedElsewhere::note($preview->trackedElsewhere),
            'otherPack' => $size === null || $trackedSizes === [] || $samePack ? null : self::otherPackNote($size, $trackedSizes),
            'doubtsSameProduct' => $preview->doubtsSameProduct,
            'barcodeShop' => $barcodeShop,
            'samePack' => $samePack,
            // A shared barcode settles the check without the AI, and has its
            // own badge.
            'matchPercent' => $preview->sameProductChance === null || $preview->doubtsSameProduct || $barcodeShop !== null
                ? null
                : (int) round($preview->sameProductChance * 100),
            'aiPrompt' => AiPromptPresenter::at(AiPromptPlace::AddShop, $user),
            'offersAiCheck' => TypeSafeClient::configured(),
        ];
    }

    /**
     * The product on its own, for the review of a suggested shop.
     *
     * @return array<string, mixed>
     */
    public static function product(Product $product): array
    {
        $cheapest = $product->cheapestShop;
        $sizes = $product->shops
            ->map(static fn (Shop $shop): ?PackSize => $shop->packSize())
            ->filter()
            ->map(static fn (PackSize $size): string => UnitWord::pack($size))
            ->unique();

        return [
            'id' => $product->id,
            'title' => $product->title,
            'image' => ProductPresenter::thumbnail($product),
            'size' => $sizes->isEmpty() ? null : $sizes->implode(', '),
            'cheapest' => $cheapest?->current_price === null ? null : __(':price at :shop', [
                'price' => MoneyFormatter::format((string) $cheapest->current_price, $product->currency),
                'shop' => $cheapest->displayName(),
            ]),
            'currency' => $product->currency,
            'shops' => array_values($product->shops->map(static function (Shop $shop) use ($product): array {
                $size = $shop->packSize();

                return [
                    'id' => (string) $shop->id,
                    'shop' => [...ShopPresenter::name($shop->host), 'name' => $shop->displayName()],
                    'size' => $size === null ? null : UnitWord::pack($size),
                    'price' => $shop->current_price === null ? null : MoneyFormatter::format((string) $shop->current_price, $product->currency),
                ];
            })->all()),
        ];
    }

    /**
     * A note when the page sells another pack size than every shop already
     * tracked, in the same unit: 450 g where the other shops sell 930 g. A
     * product may track several sizes, compared per kilo, litre or piece, so
     * the note informs and does not warn.
     *
     * @param  list<PackSize>  $trackedSizes
     */
    private static function otherPackNote(PackSize $size, array $trackedSizes): string
    {
        return __('This page sells :pack. Your other shops sell :others. DipCatch compares them per :unit.', [
            'pack' => UnitWord::pack($size),
            'others' => implode(', ', array_map(UnitWord::pack(...), $trackedSizes)),
            'unit' => UnitWord::noun($size->unit),
        ]);
    }

    /**
     * @return list<PackSize>
     */
    private static function trackedSizesIn(Product $product, string $unit): array
    {
        $sizes = [];

        foreach ($product->shops as $shop) {
            $size = $shop->packSize();

            if ($size !== null && $size->unit === $unit) {
                $sizes[$size->quantity . $size->unit] ??= $size;
            }
        }

        return array_values($sizes);
    }

    private static function barcodeShop(Product $product, ShopDraft $draft): ?string
    {
        $gtin = Gtin::normalize($draft->gtin);

        return $gtin === null ? null : $product->shops->first(static fn (Shop $shop): bool => Gtin::normalize($shop->gtin) === $gtin)?->host;
    }
}

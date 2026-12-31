<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Billing\PlanLimits;
use App\Enums\PackExclusion;
use App\Enums\SupportRequestType;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Support\ComparablePacks;
use App\Support\DiscountCheck;
use App\Support\HeadlinePrice;
use App\Support\MoneyFormatter;
use App\Support\OwnerPackSizeField;
use App\Support\PackLine;
use App\Support\PriceBeforeDiscount;
use App\Support\PriceVerdicts;
use App\Support\ShopPriceVerdict;
use App\Support\UnitWord;

/**
 * The shop comparison on the product page: a row for each shop, and the room
 * the plan leaves for another one.
 */
final class ProductShopsPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function of(Product $product, HeadlinePrice $headline, User $user): array
    {
        $packs = $headline->packs;
        $shops = $packs->tableOrder($product->shops()->orderBy('current_price')->get(), $product->eligibleShops());
        $discounts = PriceBeforeDiscount::forShops($product, $shops);
        $verdicts = PriceVerdicts::forShops($shops);
        $isComparison = $shops->count() > 1;

        return [
            ...self::texts($packs),
            'rows' => array_values($shops->map(static fn (Shop $shop): array => self::row(
                $shop,
                $packs,
                $user,
                $discounts[$shop->id] ?? null,
                $verdicts[$shop->id] ?? null,
                isBestValue: $isComparison && $headline->bestValue?->id === $shop->id,
            ))->all()),
            'canAdd' => app(PlanLimits::class)->canAddShop($product),
            'limit' => $user->entitlements()->maxShopsPerProduct(),
            'gtinWarning' => $product->showsGtinWarning()
                ? __('These shops report different article numbers (EAN): :shops. They may be different pack sizes or products.', ['shops' => implode(', ', $product->mismatchedGtinHosts())])
                : null,
            'sizeInDoubt' => $packs->hasComparisonUnit() && $shops->contains(static fn (Shop $shop): bool => ! $shop->isReference() && $packs->for($shop)?->isSizeInDoubt() === true),
            'packUnits' => OwnerPackSizeField::UNITS,
        ];
    }

    /**
     * What the table compares on, in words.
     *
     * @return array{subheading: string, priceLabel: string, unitPriceHint: ?string}
     */
    private static function texts(ComparablePacks $packs): array
    {
        if (! $packs->hasComparisonUnit()) {
            return ['subheading' => __('Sorted by price.'), 'priceLabel' => __('Price'), 'unitPriceHint' => null];
        }

        $unit = (string) UnitWord::forComparison($packs);

        return [
            'subheading' => __('Same product, different pack sizes. Sorted by price :unit.', ['unit' => $unit]),
            'priceLabel' => __('Price :unit', ['unit' => $unit]),
            'unitPriceHint' => $packs->leadsWithItems()
                ? __('Price per item: the pack price divided by the number of items, so a set and a single one compare fairly.')
                : __('Price :unit: the pack price divided by the pack size, so packs of different sizes compare fairly.', ['unit' => $unit]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(Shop $shop, ComparablePacks $packs, User $user, ?DiscountCheck $discount, ?ShopPriceVerdict $verdict, bool $isBestValue): array
    {
        // The size the comparison uses: the shop's own, or the one it borrowed
        // from its siblings, which the unit price beside it marks as estimated.
        $line = PackLine::of($shop, $packs);
        $conditional = $shop->conditionalOffer();
        $perUnit = $packs->hasComparisonUnit() && ! $shop->isReference();
        // With no comparison only a link's note, or a price nobody here pays, says something.
        $hasUnitPrice = $perUnit || $shop->isReference() || $shop->notAConsumerPriceReason() !== null;

        return [
            'id' => $shop->id,
            'shop' => ShopPresenter::link($shop),
            'url' => $shop->url,
            'notes' => $shop->notes,
            'reportUrl' => route('app.support', ['type' => SupportRequestType::ShopIssue->value, 'shop_url' => $shop->url], absolute: false),
            // The figure the shops are compared on leads, with the pack price under it.
            'perUnit' => $perUnit,
            'packSize' => $line->sizeText,
            'price' => ShopPresenter::price($shop),
            'unitPrice' => $hasUnitPrice ? ShopPresenter::unitPrice($shop, $packs) : null,
            'pack' => $perUnit ? self::pack($shop, $line) : null,
            'isBestValue' => $perUnit && $isBestValue,
            'asksPackSize' => self::asksPackSize($shop, $packs),
            'verdict' => ShopPresenter::verdict($verdict),
            'deal' => DealPresenter::of($shop, beforeDiscount: $discount, packs: $packs),
            // Named, so the price above is not read as everyone's price.
            'conditional' => $conditional === null ? null : $conditional->label . ' · ' . MoneyFormatter::format($conditional->price, $shop->currency),
            // Also for a shop DipCatch stopped reading: "Price read" beside it says that it fails.
            ...ShopPresenter::lastReadStock($shop),
            'freshness' => ShopPresenter::freshness($shop, $user),
            'ownSize' => self::ownSize($shop, $packs),
        ];
    }

    /**
     * @return array{line: ?array<string, mixed>, price: string, hint: string}
     */
    private static function pack(Shop $shop, PackLine $line): array
    {
        return [
            'line' => ShopPresenter::packLine($line),
            'price' => MoneyFormatter::format($line->price, $shop->currency),
            'hint' => $line->size === null || $line->estimated
                ? __('Pack price: what :shop charges for one pack.', ['shop' => $shop->displayName()])
                : __('Pack price: what :shop charges for :size.', ['shop' => $shop->displayName(), 'size' => UnitWord::pack($line->size)]),
        ];
    }

    /**
     * Whether the owner can help with "How much is in this pack?". Once the
     * product compares per unit, a stated size that cannot be read is unknown
     * too, but an owner's size never counts there.
     */
    private static function asksPackSize(Shop $shop, ComparablePacks $packs): bool
    {
        if ($shop->isReference() || $shop->packSize() !== null || $shop->notAConsumerPriceReason() !== null) {
            return false;
        }

        return $packs->hasComparisonUnit()
            ? $packs->for($shop)?->exclusion === PackExclusion::SizeUnknown
            : $shop->ownerPackSize() === null;
    }

    /**
     * What the pack size fields open with, or null when the page states a size
     * itself and there is nothing to fill in.
     *
     * @return array{amount: string, unit: string}|null
     */
    private static function ownSize(Shop $shop, ComparablePacks $packs): ?array
    {
        if ($shop->isReference() || $shop->packSize() !== null) {
            return null;
        }

        return OwnerPackSizeField::of($shop) ?? ['amount' => '', 'unit' => OwnerPackSizeField::defaultUnit($packs->unit())];
    }
}

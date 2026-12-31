<?php declare(strict_types=1);

namespace App\Actions\Tracking;

use App\Actions\Shops\ProbeShopUrl;
use App\Actions\Shops\ShopDraft;
use App\Actions\Shops\TrackedElsewhere;
use App\Models\FailedShopPage;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\PriceAdapters\VariantCandidate;
use App\Services\TypeSafe\ShopMatchCheck;
use App\Support\AltPackSize;
use App\Support\Drafts\DraftToken;
use App\Support\PackSize;
use App\Support\PromotedPackSize;
use Illuminate\Support\Facades\Config;

/**
 * Reads a page for one existing product, and issues the product-bound draft
 * that {@see ConfirmShop} attaches.
 */
final readonly class PreviewShopForProduct
{
    public function __construct(
        private ProbeShopUrl $probe,
        private ShopMatchCheck $shopMatch,
    ) {}

    /**
     * @param  array{price?: ?string, title?: ?string, image?: ?string}  $selectors  The person's own, for a page DipCatch cannot read by itself.
     * @param  ?string  $manualCurrency  What a price read with those selectors is in.
     * @param  bool  $countsItems  Whether the pack size the AI check is asked about counts the items in the page's title.
     */
    public function __invoke(User $user, Product $product, string $url, ?string $variantKey = null, array $selectors = [], ?string $manualCurrency = null, bool $countsItems = false): ShopPreview
    {
        // With the product, so a URL already on it comes back as a duplicate
        // before anything is fetched.
        $outcome = ($this->probe)($product, $url, $user, $selectors, $manualCurrency, $variantKey);
        FailedShopPage::recordOutcome($url, $outcome, $user, $selectors);

        if (! $outcome->isSuccess()) {
            return new ShopPreview($outcome, variantKey: $variantKey);
        }

        $variantKey = $outcome->pickedVariantKey ?? $variantKey;
        $snapshot = ShopDraft::flatten($outcome);

        $otherVariants = $outcome->pickedVariantKey === null ? [] : array_values(array_filter(
            $outcome->variants,
            static fn (VariantCandidate $variant): bool => $variant->key !== $outcome->pickedVariantKey,
        ));

        $sameProduct = $this->shopMatch->draft($product, ShopDraft::fromSnapshot(
            $snapshot,
            (string) $outcome->normalizedUrl,
            (string) $outcome->adapterKey,
            countsItems: $countsItems,
        ));

        return new ShopPreview(
            outcome: $outcome,
            snapshot: $snapshot,
            draft: DraftToken::issue($user, $snapshot, (string) $outcome->normalizedUrl, (string) $outcome->adapterKey, $variantKey, $product->id, selectors: $selectors),
            variantKey: $variantKey,
            variantPicked: $outcome->pickedVariantKey !== null,
            otherVariants: $otherVariants,
            packSizeMismatch: self::packSizeMismatch($product, $snapshot),
            doubtsSameProduct: $sameProduct !== null && $sameProduct < Config::float('dipcatch.shop_checks.warn_below'),
            // Across products the same URL is allowed (a variant page serves
            // several), so name the user's other products on this page.
            trackedElsewhere: TrackedElsewhere::productTitles(
                $user->getKey(),
                $outcome->normalizedUrl,
                $variantKey,
                excludeProductId: $product->getKey(),
            ),
            sameProductChance: $sameProduct,
        );
    }

    /**
     * When this page sells a different amount from the shops already on the
     * product.
     *
     * Not a refusal: a near-match is often what a person wants, and shops do
     * write the same pack differently. But a 227 g bag attached to a 333 g
     * product reads as a cheaper price rather than a smaller bag.
     *
     * @param  array<string, mixed>  $snapshot
     */
    private static function packSizeMismatch(Product $product, array $snapshot): ?PackSizeMismatch
    {
        $drafted = PackSize::resolve(
            is_string($snapshot['pack_size'] ?? null) ? $snapshot['pack_size'] : null,
            (bool) ($snapshot['pack_size_authoritative'] ?? false),
            is_string($snapshot['title'] ?? null) ? $snapshot['title'] : null,
            (bool) ($snapshot['pack_size_whole_pack'] ?? false),
            countsItems: $product->category?->department()->countsItems() === true,
        ) ?? PromotedPackSize::first(PromotedPackSize::statedIn($snapshot));

        if (! $drafted instanceof PackSize) {
            return null;
        }

        $existing = $product->shops
            ->map(fn (Shop $shop): ?PackSize => $shop->packSize())
            ->filter()
            ->map(fn (PackSize $size): string => $size->quantity . '|' . $size->unit)
            ->unique();

        // Nothing to compare against, or the product already holds a mixture
        // the caller can see for itself.
        if ($existing->count() !== 1) {
            return null;
        }

        if ($existing->first() === $drafted->quantity . '|' . $drafted->unit) {
            return null;
        }

        // A shop that states the same pack twice — 20 pieces and 560 g — sells
        // the 560 g this page offers, whichever size it leads with.
        if ($product->shops->contains(fn (Shop $shop): bool => $shop->altPackSize()?->isSameSizeAs($drafted) === true)) {
            return null;
        }

        $draftedAlt = AltPackSize::first(
            is_array($snapshot['alt_pack_sizes'] ?? null) ? array_values(array_filter($snapshot['alt_pack_sizes'], is_string(...))) : [],
            (bool) ($snapshot['alt_pack_sizes_authoritative'] ?? false),
            $drafted,
            is_string($snapshot['title'] ?? null) ? $snapshot['title'] : null,
        );

        if ($draftedAlt !== null && $existing->first() === $draftedAlt->quantity . '|' . $draftedAlt->unit) {
            return null;
        }

        return new PackSizeMismatch($drafted, $product->shops->map(fn (Shop $shop): ?PackSize => $shop->packSize())->filter()->first());
    }
}

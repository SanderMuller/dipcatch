<?php declare(strict_types=1);

namespace App\Actions\Tracking;

use App\Actions\Shops\ProbeShopUrl;
use App\Actions\Shops\ShopDraft;
use App\Actions\Shops\TrackedElsewhere;
use App\Models\FailedShopPage;
use App\Models\User;
use App\Support\Drafts\DraftToken;

/**
 * Reads a page for a product that does not exist yet, and issues the draft
 * that {@see ConfirmNewProduct} turns into one.
 *
 * Shared by every client, so they all follow one set of rules.
 */
final readonly class PreviewNewProduct
{
    public function __construct(private ProbeShopUrl $probe) {}

    /**
     * @param  array{price?: ?string, title?: ?string, image?: ?string}  $selectors  The person's own, for a page DipCatch cannot read by itself.
     * @param  ?string  $manualCurrency  What a price read with those selectors is in.
     */
    public function __invoke(User $user, string $url, ?string $variantKey = null, ?string $titleOverride = null, array $selectors = [], ?string $manualCurrency = null): NewProductPreview
    {
        $outcome = ($this->probe)(null, $url, $user, $selectors, $manualCurrency, $variantKey);
        FailedShopPage::recordOutcome($url, $outcome, $user, $selectors);

        if (! $outcome->isSuccess()) {
            return new NewProductPreview($outcome, snapshot: null, alreadyTrackedAs: [], draft: null);
        }

        $snapshot = ShopDraft::flatten($outcome);

        return new NewProductPreview(
            outcome: $outcome,
            snapshot: $snapshot,
            alreadyTrackedAs: TrackedElsewhere::productTitles($user->getKey(), $outcome->normalizedUrl, $variantKey),
            draft: DraftToken::issue(
                $user,
                $snapshot,
                (string) $outcome->normalizedUrl,
                (string) $outcome->adapterKey,
                $variantKey,
                titleOverride: $titleOverride,
                selectors: $selectors,
            ),
        );
    }
}

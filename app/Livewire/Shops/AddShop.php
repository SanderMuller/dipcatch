<?php declare(strict_types=1);

namespace App\Livewire\Shops;

use App\Actions\Shops\AttachShop;
use App\Actions\Shops\KeepShopAsLink;
use App\Actions\Shops\ProbeOutcome;
use App\Actions\Shops\ProbeShopUrl;
use App\Actions\Shops\TrackedElsewhere;
use App\Actions\Suggestions\SuggestShops;
use App\Billing\PlanLimitReached;
use App\Enums\ProbeFailure;
use App\Livewire\Concerns\DrivesShopProbe;
use App\Models\CatalogueLink;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Models\WebShopFinding;
use App\Services\ShopDiscovery\WebShopDiscovery;
use App\Services\TypeSafe\ShopMatchCheck;
use App\Support\DashboardSuggestions;
use App\Support\Gtin;
use App\Support\PackSize;
use App\Support\UnitWord;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Add-shop form for an existing product. The probe state machine lives
 * in DrivesShopProbe; this component owns persistence on Confirm.
 */
final class AddShop extends Component
{
    use DrivesShopProbe;

    public Product $product;

    /** Keep suggestions visible whenever the add-shop form is open. */
    public bool $expandSuggestions = true;

    /** Jev's chance that the previewed shop sells the same product, in any pack size; null when unchecked. */
    #[Locked]
    public ?float $sameProductChance = null;

    /**
     * The dashboard suggestion this form reviews in the review dialog, or
     * null on the product page. The dialog reads the shop's page as soon as
     * it shows, and offers to decline or skip the suggestion.
     *
     * @var array{url: string, shop: string, findingId: ?int, chain: ?string, externalId: ?string}|null
     */
    #[Locked]
    public ?array $review = null;

    /**
     * @param  array{url: string, shop: string, findingId: ?int, chain: ?string, externalId: ?string}|null  $review
     */
    public function mount(Product $product, ?array $review = null): void
    {
        Gate::authorize('view', $product);

        $this->product = $product;
        $this->manualCurrency = $product->currency !== '' ? $product->currency : 'EUR';
        $this->review = $review;
    }

    /** Reads the reviewed suggestion's page, once the dialog has drawn its loading state. */
    public function startReview(ProbeShopUrl $probe): void
    {
        if ($this->review === null || $this->state !== 'idle') {
            return;
        }

        $this->useSuggestion($this->review['url'], $probe, $this->review['findingId']);
    }

    /**
     * Not the same product: the suggestion is hidden for this product, as
     * "Hide for this product" does, and the dialog moves on.
     */
    public function decline(SuggestShops $suggest): void
    {
        Gate::authorize('view', $this->product);

        if ($this->review === null) {
            return;
        }

        if ($this->review['findingId'] !== null) {
            WebShopFinding::query()
                ->where('product_id', $this->product->id)
                ->whereKey($this->review['findingId'])
                ->update(['dismissed_at' => now()]);
        } elseif ($this->review['chain'] !== null && $this->review['externalId'] !== null) {
            $suggest->dismiss($this->product, $this->review['chain'], $this->review['externalId']);
        }

        $this->dispatch('suggestion-reviewed', outcome: 'declined');
    }

    /** Leaves the suggestion for later and moves on. */
    public function skip(): void
    {
        $this->dispatch('suggestion-reviewed', outcome: 'skipped');
    }

    /**
     * A suggestion hands over a URL; the flow from here is the normal one. A
     * web suggestion also names its finding: the probe asks for the variant
     * its read picked.
     */
    #[On('suggest-shop')]
    public function useSuggestion(string $url, ProbeShopUrl $probe, ?int $findingId = null): void
    {
        Gate::authorize('view', $this->product);

        $finding = $findingId === null ? null : WebShopFinding::query()->where('product_id', $this->product->id)->find($findingId);

        $url = $finding instanceof WebShopFinding ? ($finding->add_url ?? $finding->url) : $url;

        $this->resetProbeState();
        $this->url = $url;

        $this->runProbe($probe, variantKey: $finding?->variant_key);

        if ($this->pageIsGone()) {
            $this->dropSuggestion($finding);
        }

        // Whatever the probe answered, the suggestion's button stops saying
        // "Adding…"; the form now shows the preview or the error.
        $this->dispatch('shop-probe-finished');
    }

    /** Whether the shop answered that it no longer has the product's page. */
    public function pageIsGone(): bool
    {
        return $this->state === 'error'
            && ProbeFailure::tryFrom((string) $this->errorCode)?->saysGone($this->errorContext) === true;
    }

    /** A suggestion whose page is gone leads nowhere for anyone, so it goes without being asked. */
    private function dropSuggestion(?WebShopFinding $finding): void
    {
        $finding?->markGone();

        if (($this->review['chain'] ?? null) !== null && $this->review['externalId'] !== null) {
            CatalogueLink::record($this->review['chain'], $this->review['externalId'], alive: false);
        }

        if ($this->product->user instanceof User) {
            DashboardSuggestions::forget($this->product->user);
        }

        $this->dispatch($this->review === null ? 'shop-suggestions-changed' : 'suggestion-gone');
    }

    /** Moves on from a suggestion whose page is gone. */
    public function next(): void
    {
        $this->dispatch('suggestion-reviewed', outcome: 'gone');
    }

    protected function probeSubject(): Product
    {
        return $this->product;
    }

    protected function draftCountsItems(): bool
    {
        return $this->product->category?->department()->countsItems() === true;
    }

    protected function onPreviewShown(ProbeOutcome $outcome): void
    {
        $this->sameProductChance = app(ShopMatchCheck::class)->draft($this->product, $this->shopDraft());
    }

    /**
     * A pasted Klarna page on a product web discovery runs for: its shops are
     * looked up, and the refusal says so.
     *
     * @param  array<string, mixed>|null  $context
     * @return array<string, mixed>|null
     */
    protected function failureContext(ProbeOutcome $outcome, ?array $context): ?array
    {
        $klarnaUrl = $context['klarna_url'] ?? null;

        if ($context === null || $outcome->errorCode !== ProbeFailure::NotAShop || ! is_string($klarnaUrl) || ! app(WebShopDiscovery::class)->useKlarnaPage($this->product, $klarnaUrl)) {
            return $context;
        }

        return $context + ['looking_up' => true];
    }

    protected function onProbeReset(): void
    {
        $this->sameProductChance = null;
    }

    /** Whether Jev doubts the previewed shop sells this product. */
    public function doubtsSameProduct(): bool
    {
        return $this->sameProductChance !== null
            && $this->sameProductChance < Config::float('dipcatch.shop_checks.warn_below');
    }

    /**
     * A note when the previewed page sells another pack size than every shop
     * already tracked, in the same unit: 450 g where the other shops sell
     * 930 g. A product may track several sizes, compared per kilo, litre or
     * piece, so the note informs and does not warn.
     */
    public function otherPackNote(): ?string
    {
        $size = $this->snapshotPackSize();
        $tracked = $this->trackedPackSizesInPageUnit();

        if (! $size instanceof PackSize || $tracked === [] || $this->sellsTrackedPack()) {
            return null;
        }

        return __('This page sells :pack. Your other shops sell :others. DipCatch compares them per :unit.', [
            'pack' => UnitWord::pack($size),
            'others' => implode(', ', array_map(UnitWord::pack(...), $tracked)),
            'unit' => UnitWord::noun($size->unit),
        ]);
    }

    public function sellsTrackedPack(): bool
    {
        $size = $this->snapshotPackSize();

        return $size instanceof PackSize
            && array_any($this->trackedPackSizesInPageUnit(), fn (PackSize $other): bool => $other->isSameSizeAs($size));
    }

    public function barcodeMatchHost(): ?string
    {
        $gtin = Gtin::normalize($this->snapshot['gtin'] ?? null);

        if ($gtin === null) {
            return null;
        }

        $match = $this->product->shops->first(fn (Shop $shop): bool => Gtin::normalize($shop->gtin) === $gtin);

        return $match instanceof Shop ? $match->host : null;
    }

    /** A barcode match settles the check without the AI (chance 1.0), so its own badge says it instead. */
    public function sameProductPercent(): ?int
    {
        if ($this->sameProductChance === null || $this->doubtsSameProduct() || $this->barcodeMatchHost() !== null) {
            return null;
        }

        return (int) round($this->sameProductChance * 100);
    }

    /**
     * @return list<PackSize>
     */
    private function trackedPackSizesInPageUnit(): array
    {
        $size = $this->snapshotPackSize();

        if (! $size instanceof PackSize) {
            return [];
        }

        return $this->product->shops
            ->map(fn (Shop $shop): ?PackSize => $shop->packSize())
            ->filter(fn (?PackSize $other): bool => $other instanceof PackSize && $other->unit === $size->unit)
            ->unique(fn (PackSize $other): string => $other->quantity . $other->unit)
            ->values()
            ->all();
    }

    /**
     * The user's other products already on this page, for the preview.
     *
     * A note, not a refusal: the same URL on two products is legitimate when
     * each tracks its own variant, and the person adding it is the one who
     * knows which case this is.
     */
    public function alreadyTrackedNote(): ?string
    {
        return TrackedElsewhere::note(TrackedElsewhere::productTitles(
            $this->product->user_id,
            $this->normalizedUrl,
            $this->chosenVariantKey,
            excludeProductId: $this->product->getKey(),
        ));
    }

    /**
     * Runs on every probe path — `probe()`, `probeWithSelectors()`,
     * `selectVariant()` and `showManualSelector()` alike. Livewire re-hydrates
     * `$product` from the request on each call without authorizing it, so the
     * ownership check belongs here, not in mount().
     */
    protected function authorizeProbeSubject(): void
    {
        Gate::authorize('view', $this->product);
    }

    protected function defaultManualCurrency(): string
    {
        return $this->product->currency !== '' ? $this->product->currency : 'EUR';
    }

    public function confirm(): void
    {
        Gate::authorize('view', $this->product);

        if ($this->state !== 'preview' || $this->snapshot === null
            || $this->normalizedUrl === null || $this->host === null
            || $this->adapterKey === null) {
            return;
        }

        $draft = $this->shopDraft();

        try {
            $offerId = (string) app(AttachShop::class)($this->product, $draft)->id;
        } catch (PlanLimitReached $e) {
            Notification::make()
                ->warning()
                ->title('You have used all your free products')
                ->body($e->getMessage())
                ->persistent()
                ->send();

            return;
        }

        $this->dispatch('shop-added', offerId: $offerId);
        $this->resetProbeState();
    }

    /**
     * Whether the wall this URL hit is one worth keeping the link behind.
     *
     * Read from the failure rather than offered on every error: a rate limit
     * clears in seconds, and offering a permanent second-class row there would
     * turn "wait a moment" into a decision.
     */
    public function canKeepAsLink(): bool
    {
        return $this->state === 'error'
            && $this->url !== ''
            && ProbeFailure::tryFrom((string) $this->errorCode)?->isWorthKeepingAsLink() === true;
    }

    /**
     * Keep the page as a link: no price, out of both answers, retried weekly.
     *
     * Finding a shop that sells the thing is the slow part, and this is the
     * moment that work would otherwise be thrown away.
     */
    public function keepAsLink(KeepShopAsLink $keep): void
    {
        Gate::authorize('view', $this->product);

        if (! $this->canKeepAsLink()) {
            return;
        }

        try {
            $shop = $keep($this->product, $this->url, (string) $this->errorCode);
        } catch (InvalidArgumentException) {
            $this->failWith(ProbeFailure::InvalidUrl->value, context: null);

            return;
        } catch (PlanLimitReached $e) {
            Notification::make()
                ->warning()
                ->title('You have used all your shops on this product')
                ->body($e->getMessage())
                ->persistent()
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title('Kept as a link')
            ->body('DipCatch cannot read ' . $shop->displayName() . ', so it holds no price and never decides the cheapest or the best value. It is checked again once a week, and starts being tracked by itself if the page becomes readable.')
            ->send();

        $this->dispatch('shop-added', offerId: (string) $shop->id);
        $this->resetProbeState();
    }

    public function cancel(): void
    {
        Gate::authorize('view', $this->product);

        $this->resetProbeState();
    }

    public function render(): View
    {
        return view($this->review === null ? 'livewire.shops.add-shop' : 'livewire.shops.review-shop');
    }
}

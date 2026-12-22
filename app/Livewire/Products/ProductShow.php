<?php declare(strict_types=1);

namespace App\Livewire\Products;

use App\Actions\Products\CategoriseProduct;
use App\Actions\Shops\ProbeBudget;
use App\Actions\Shops\SaveOwnerPackSize;
use App\Billing\Entitlements;
use App\Billing\HistoryWindow;
use App\Billing\Plan;
use App\Billing\PlanLimits;
use App\Charts\PriceHistorySeries;
use App\Enums\CategorySource;
use App\Enums\ScrapeStatus;
use App\Jobs\CheckShopPrice;
use App\Livewire\ShoppingList\HeaderMenu;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Services\Drops\LargeDropConfirmation;
use App\Services\ShopDiscovery\WebShopDiscovery;
use App\Support\AlertRules;
use App\Support\OwnerPackSizeField;
use App\Support\PriceBeforeDiscount;
use App\Support\PriceVerdicts;
use App\Support\UrlNormalizer;
use Carbon\CarbonInterface;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * One product: its price, the shops it is tracked at, and the history chart.
 *
 * The chart's rows come from the server so the plan window is decided in
 * one place — `$range` arrives from the client, and
 * `HistoryWindow::start()` clamps it whatever the menu offered.
 */
final class ProductShow extends Component
{
    public Product $product;

    #[Url(as: 'range', except: '90')]
    public string $range = '90';

    /**
     * Opens the add-shop disclosure on arrival.
     *
     * The dashboard nudge that asks for a second shop links here, so the
     * control it promised is already open when the page paints. It is a Url
     * property rather than a read of `request()`: a Livewire update request
     * carries no query string, so a request read would snap the form shut on
     * the first roundtrip.
     */
    #[Url(as: 'add-shop', except: false)]
    public bool $openAddShop = false;

    /**
     * A shop page the add-shop form checks on arrival: the dashboard's "Add
     * this shop" links here with it. A Url property for the reason
     * `$openAddShop` is one.
     */
    #[Url(as: 'suggest', except: null)]
    public ?string $suggestUrl = null;

    /** The web suggestion behind `$suggestUrl`, as the query string gives it. */
    #[Url(as: 'finding', except: null)]
    public ?string $suggestFinding = null;

    public ?string $shopMessage = null;

    /** The shop whose panel is open, and the fields it is editing. */
    // @phpstan-ignore hihaho.livewire.unlockedIdProperty (the view clears it to close the panel, and shop() authorizes every use)
    public ?string $editingShopId = null;

    public string $editingUrl = '';

    public string $editingNotes = '';

    /** "How much is in this pack?" for a shop whose page states no size: the owner's amount, or empty. */
    public string $editingPackAmount = '';

    /** A key of {@see OwnerPackSizeField::UNITS}. */
    public string $editingPackUnit = 'g';

    public ?string $shareMessage = null;

    public function mount(Product $product): void
    {
        // Ownership is checked here, not left to a scoped query: this component
        // is reached by route-model binding on an id from the URL.
        $this->authorize('view', $product);

        $this->product = $product;

        // Only a web page is handed to the form; anything else is dropped.
        if ($this->suggestUrl !== null && preg_match('#^https?://#i', $this->suggestUrl) !== 1) {
            $this->suggestUrl = null;
        }

        if ($this->suggestUrl === null || $this->suggestFinding === null || ! ctype_digit($this->suggestFinding)) {
            $this->suggestFinding = null;
        }
    }

    /**
     * Load one shop into the edit panel.
     *
     * The values ride on the component rather than being written into the
     * markup: a URL or a note interpolated into an Alpine attribute breaks
     * the page's JavaScript the moment it contains a quote.
     */
    public function editShop(string $shopId): void
    {
        $shop = $this->shop($shopId);

        $this->authorize('update', $shop);

        $this->editingShopId = $shop->id;
        $this->editingUrl = $shop->url;
        $this->editingNotes = $shop->notes ?? '';
        $owner = OwnerPackSizeField::of($shop);
        $this->editingPackAmount = $owner['amount'] ?? '';
        $this->editingPackUnit = $owner['unit'] ?? OwnerPackSizeField::defaultUnit($this->product->comparablePacks()->unit());
        $this->shopMessage = null;
        $this->resetErrorBag('editingPackAmount');
    }

    public function askPackSize(string $shopId): void
    {
        $this->editShop($shopId);
        $this->dispatch('ask-pack-size');
    }

    public function saveEditedUrl(): void
    {
        if ($this->editingShopId !== null) {
            $this->saveShopUrl($this->editingShopId, $this->editingUrl);
        }
    }

    public function saveEditedNotes(): void
    {
        if ($this->editingShopId !== null) {
            $this->saveShopNotes($this->editingShopId, $this->editingNotes);
        }
    }

    public function saveEditedPackSize(SaveOwnerPackSize $save): void
    {
        if ($this->editingShopId === null) {
            return;
        }

        $shop = $this->shop($this->editingShopId);
        $this->authorize('update', $shop);
        $this->resetErrorBag('editingPackAmount');

        $text = OwnerPackSizeField::text($this->editingPackAmount, $this->editingPackUnit, 'editingPackAmount');
        $save($this->product, $shop->id, $text, 'editingPackAmount');

        $this->product->refresh();
        $this->shopMessage = $text === '' ? __('Your size removed.') : __('Size saved.');
    }

    /**
     * Public sharing: create, replace or withdraw the link.
     *
     * Every write is an atomic conditional UPDATE against the slug this
     * component last saw, not a read-then-write. Two tabs on the same product
     * would otherwise overwrite each other, and the loser would hand out a URL
     * that had already stopped working.
     */
    public function generateShareLink(): void
    {
        $this->authorize('update', $this->product);

        if (! $this->canShare()) {
            $this->shareMessage = 'Public sharing is part of Pro.';

            return;
        }

        $updated = Product::query()
            ->whereKey($this->product->getKey())
            ->whereNull('share_slug')
            ->update(['share_slug' => Str::random(32)]);

        $this->product->refresh();

        $this->shareMessage = $updated === 0
            ? 'This product was already shared in another tab.'
            : 'Public link created.';
    }

    public function rotateShareLink(): void
    {
        $this->authorize('update', $this->product);

        // Replacing needs a link to replace: without one this would create a
        // first link, which a free account may no longer do.
        if ($this->product->share_slug === null) {
            return;
        }

        // Conditional on the slug we saw rather than merely on "still shared":
        // a stop-then-share elsewhere has already issued a new URL, and
        // rotating would silently revoke it.
        $updated = Product::query()
            ->whereKey($this->product->getKey())
            ->where('share_slug', $this->product->share_slug)
            ->update(['share_slug' => Str::random(32)]);

        $this->product->refresh();

        $this->shareMessage = $updated === 0
            ? 'The link changed in another tab, so nothing was rotated.'
            : 'Public link replaced. The old one stops working now.';
    }

    public function stopSharing(): void
    {
        $this->authorize('update', $this->product);

        $updated = Product::query()
            ->whereKey($this->product->getKey())
            ->where('share_slug', $this->product->share_slug)
            ->update(['share_slug' => null]);

        $this->product->refresh();

        $this->shareMessage = $updated === 0
            ? 'The link changed in another tab, so nothing was withdrawn.'
            : 'Public sharing stopped. The link now returns a 404.';
    }

    /**
     * The add-shop form writes the shop and the recompute that follows it, so
     * this page is stale until it renders again. The listener needs no body:
     * `render()` re-reads the shops, and Livewire rehydrates `$product` from
     * the row, which `AttachShop` has already updated.
     */
    #[On('shop-added')]
    public function refreshShops(): void {}

    /** A change made in the header menu; Livewire rehydrates `$product` from the row. */
    #[On('shopping-list-changed')]
    public function refreshList(): void {}

    public function togglePaused(): void
    {
        $this->authorize('update', $this->product);

        $this->product->forceFill(['active' => ! $this->product->active])->save();
        $this->product->refresh();
    }

    private function canShare(): bool
    {
        return $this->product->user?->entitlements()->allowsSharing() === true;
    }

    /** Hides the article-number warning until a shop brings another number. */
    public function hideGtinWarning(): void
    {
        $this->authorize('update', $this->product);

        $this->product->forceFill(['gtin_warning_hidden_for' => $this->product->gtinWarningKey()])->save();
        $this->product->refresh();
    }

    /**
     * Puts the product on the account's shopping list, or takes it off. The
     * list writes refresh the product, so the button changes in this response.
     */
    public function toggleShoppingList(): void
    {
        $this->authorize('update', $this->product);

        if ($this->product->isOnShoppingList()) {
            $this->product->removeFromShoppingList();
            Flux::toast(text: __('Removed from your shopping list.'));
        } else {
            $this->product->addToShoppingList();
            Flux::toast(text: __('Added to your shopping list.'));
        }

        $this->dispatch('shopping-list-changed')->to(HeaderMenu::class);
    }

    /**
     * Repair a shop's URL when the product moved. The re-check runs
     * synchronously because the person is waiting on the new price, and a
     * sync dispatch also bypasses ShouldBeUnique — a background recheck
     * already holding the per-offer lock would otherwise swallow this run.
     */
    public function saveShopUrl(string $shopId, string $url): void
    {
        $shop = $this->shop($shopId);

        $this->authorize('update', $shop);

        try {
            $normalized = UrlNormalizer::normalize(trim($url));
        } catch (InvalidArgumentException) {
            $this->shopMessage = 'That URL is not valid';

            return;
        }

        // The same link saved again is a request to check it again.
        $unchanged = UrlNormalizer::hash($normalized) === $shop->url_hash;

        $collision = ! $unchanged && Shop::query()
            ->where('product_id', $shop->product_id)
            ->where('url_hash', UrlNormalizer::hash($normalized))
            ->whereKeyNot($shop->id)
            ->exists();

        if ($collision) {
            $this->shopMessage = 'Another shop for this product already uses that URL';

            return;
        }

        // The same per-account page budget as adding a shop: without it a
        // script could make the server fetch without limit through this form.
        $user = auth()->user();
        $retryAfter = $user instanceof User ? app(ProbeBudget::class)->spend($user) : null;

        if ($retryAfter !== null) {
            $this->shopMessage = "You have checked too many links in the last minute. Try again in {$retryAfter} seconds.";

            return;
        }

        if (! $unchanged) {
            $shop->updateUrl($normalized);

            // The new page drops the owner's size; the open panel must not save it back.
            if ($shop->id === $this->editingShopId) {
                $this->editingPackAmount = '';
            }
        }

        dispatch_sync(new CheckShopPrice($shop->refresh(), manual: true));

        // The check recomputes the cheapest offer itself, except when it gives
        // up early on a rate-limited host. The offer has no price from here on,
        // so without this the product would keep advertising the old one.
        $this->product->refresh()->recomputeCheapestShop();

        $this->shopMessage = $this->urlSaveMessageFor($shop->refresh(), $unchanged);

        $this->product->refresh();
    }

    /**
     * What the re-check above actually achieved. The callout is the only place
     * the page reports it: the shops table shows a price, a stock badge and a
     * check time, and none of those say why a price is missing.
     */
    private function urlSaveMessageFor(Shop $shop, bool $unchanged): string
    {
        if ($unchanged) {
            return match ($shop->last_status) {
                ScrapeStatus::Pending => 'The shop was too busy to read now, so the price follows with the next scheduled check.',
                ScrapeStatus::Ok => 'Price re-checked',
                default => 'No price could be read from this page. Check that the link opens the product itself.',
            };
        }

        return match ($shop->last_status) {
            // Still Pending means the check gave up before it read anything,
            // and a release does nothing on a sync dispatch, so nothing runs
            // again before the scheduled recheck.
            ScrapeStatus::Pending => 'Shop URL updated. The shop was too busy to read now, so the price follows with the next scheduled check.',
            ScrapeStatus::Ok => 'Shop URL updated and price re-checked',
            default => 'Shop URL updated, but no price could be read from the new page. Check that the link opens the product itself.',
        };
    }

    /**
     * Private to the owner: shipping limits, coupons, payment quirks.
     */
    public function saveShopNotes(string $shopId, ?string $notes): void
    {
        $shop = $this->shop($shopId);

        $this->authorize('update', $shop);

        $trimmed = is_string($notes) ? trim($notes) : '';

        $shop->update(['notes' => $trimmed === '' ? null : $trimmed]);

        $this->shopMessage = 'Notes saved';
    }

    public function removeShop(string $shopId): void
    {
        $shop = $this->shop($shopId);

        $this->authorize('delete', $shop);

        $shop->delete();

        // The cheapest offer is a derived column; removing a shop can change it.
        $this->product->refresh()->recomputeCheapestShop();
        $this->product->refresh();

        app(WebShopDiscovery::class)->requeueIfStale($this->product);
        // The suggestions panel is a child component: without the event it
        // keeps listing the old suggestions and does not poll the new run.
        $this->dispatch('shop-removed');
    }

    /** Takes the category the AI suggested for a product it could not place with confidence. */
    public function acceptSuggestedCategory(): void
    {
        $this->authorize('update', $this->product);

        if ($this->product->category !== null || $this->product->suggested_category === null) {
            return;
        }

        CategoriseProduct::chooseByUser($this->product, $this->product->suggested_category);
        $this->product->save();
    }

    /** A decline is a choice, as on the edit form: the product is not asked about again. */
    public function declineSuggestedCategory(): void
    {
        $this->authorize('update', $this->product);

        if ($this->product->category !== null || $this->product->suggested_category === null) {
            return;
        }

        $this->product->forceFill(['suggested_category' => null, 'category_set_by' => CategorySource::User])->save();
    }

    public function render(): View
    {
        $shops = $this->product->comparablePacks()->tableOrder(
            $this->product->shops()->orderBy('current_price')->get(),
            $this->product->eligibleShops(),
        );

        return view('livewire.products.product-show', [
            'chart' => new PriceHistorySeries($this->product, $this->range)->fluxChart(),
            'ranges' => HistoryWindow::filters($this->historyDays()),
            'historyNotice' => $this->historyNotice(),
            'shops' => $shops,
            'discountChecks' => PriceBeforeDiscount::forShops($this->product, $shops),
            'verdicts' => PriceVerdicts::forShops($shops),
            'shareUrl' => $this->product->publicShareUrl(),
            'canShare' => $this->canShare(),
            'canAddShop' => app(PlanLimits::class)->canAddShop($this->product),
            'shopLimit' => $this->product->user?->entitlements()->maxShopsPerProduct(),
            'alertRules' => AlertRules::of($this->product),
            // The chart shows a large drop the moment it is read; the alert
            // waits for a second reading. Say so, or the silence reads as a bug.
            'awaitsConfirmation' => app(LargeDropConfirmation::class)->isAwaited($this->product),
            'categorising' => CategoriseProduct::isPending($this->product),
        ]);
    }

    /**
     * A shop of the product this page is showing.
     *
     * The policy runs first and answers for another account's shop, which is
     * the established behaviour. The product check that follows catches the
     * case the policy allows: one of this account's own shops, on a different
     * product, which the page would otherwise edit or delete unseen.
     */
    private function shop(string $shopId): Shop
    {
        $shop = Shop::query()->findOrFail($shopId);

        $this->authorize('view', $shop);

        abort_unless($shop->product_id === $this->product->id, 404);

        return $shop;
    }

    /**
     * Null when the account may read everything. An unknown owner falls back to
     * the free ceiling rather than to unlimited.
     */
    private function historyDays(): ?int
    {
        $user = $this->product->user;

        return $user === null
            ? Entitlements::of(Plan::Free)->historyDays()
            : $user->entitlements()->historyDays();
    }

    /**
     * Says why the long ranges are missing, only when this product has price
     * history older than the plan shows: on a newer product the limit hides
     * nothing yet.
     */
    private function historyNotice(): ?string
    {
        $maxDays = $this->historyDays();

        if ($maxDays === null) {
            return null;
        }

        $oldest = $this->product->cheapestHistory()->inOrder()->first()?->started_at;

        if ($oldest === null || $oldest->isAfter(now()->subDays($maxDays))) {
            return null;
        }

        return __('This product has :age of price history. Your plan shows the last :days days, Pro shows all of it.', [
            'age' => $oldest->diffForHumans(now(), CarbonInterface::DIFF_ABSOLUTE, parts: 1),
            'days' => $maxDays,
        ]);
    }
}

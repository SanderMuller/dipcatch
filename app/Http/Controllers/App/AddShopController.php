<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Suggestions\SuggestShops;
use App\Actions\Tracking\ConfirmShop;
use App\Actions\Tracking\DuplicateShop;
use App\Billing\PlanLimitReached;
use App\Billing\PlanLimits;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\AddShopRequest;
use App\Http\Requests\App\CatalogueSuggestionRequest;
use App\Http\Requests\App\KeepLinkRequest;
use App\Http\Web\Toast;
use App\Models\Product;
use App\Models\Shop;
use App\Services\Suggestions\ShopSuggestion;
use App\Support\Drafts\DraftFailure;
use App\Support\Drafts\LinkToken;
use Closure;
use Illuminate\Http\RedirectResponse;

/**
 * Adds a shop to a product: from a preview, or as a link where DipCatch
 * cannot read the page. A refusal comes back as an error under `draft` (read
 * the page again) or `limit` (the plan is full, with a toast that says so).
 */
final class AddShopController extends Controller
{
    use ReadsOwnAccount;

    public function __construct(
        private readonly ConfirmShop $confirm,
        private readonly PlanLimits $limits,
    ) {}

    public function store(AddShopRequest $request, string $product): RedirectResponse
    {
        $user = $this->user($request);
        $product = $this->ownProduct($request, $product);

        return $this->add($product, fn (): Shop|DraftFailure => ($this->confirm)($user, $product, $request->draft()));
    }

    /**
     * No price, out of both answers, tried again weekly. Finding a shop that
     * sells the thing is the slow part, and this keeps that work.
     */
    public function keepLink(KeepLinkRequest $request, string $product): RedirectResponse
    {
        $product = $this->ownProduct($request, $product);
        $link = LinkToken::open($this->user($request), $product, $request->token());

        return $link === null
            ? self::readAgain()
            : $this->add($product, fn (): Shop => $this->confirm->keepAsLink($product, $link->url, $link->reason->value), static function (Shop $shop): void {
                Toast::success(__('DipCatch cannot read :shop, so it holds no price and never decides the cheapest or the best value. It is checked again once a week, and starts being tracked by itself if the page becomes readable.', ['shop' => $shop->displayName()]), __('Kept as a link'));
            });
    }

    /**
     * Keeps a suggestion DipCatch cannot price as a link. The row is looked
     * up again here, so only a listed, untrackable suggestion can be kept,
     * and a second click finds nothing once the shop is added.
     */
    public function keepSuggestion(CatalogueSuggestionRequest $request, string $product, SuggestShops $suggest): RedirectResponse
    {
        $product = $this->ownProduct($request, $product);
        $chain = $request->chain();
        $externalId = $request->externalId();
        $suggestion = array_find(
            $suggest($product, verify: false),
            static fn (ShopSuggestion $suggestion): bool => $suggestion->chain === $chain && $suggestion->externalId === $externalId && ! $suggestion->trackable,
        );

        if (! $suggestion instanceof ShopSuggestion) {
            return back();
        }

        return $this->add($product, fn (): Shop => $this->confirm->keepAsLink($product, $suggestion->url), static function () use ($suggestion, $suggest): void {
            $suggest->forgetSuggestions();
            Toast::success(__('DipCatch cannot read :shop yet, so it holds no price and never decides the cheapest or the best value. It is checked again once a week, and starts being tracked by itself if the page becomes readable.', ['shop' => $suggestion->chainLabel]), __('Kept as a link'));
        });
    }

    /**
     * @param  Closure(): (Shop|DraftFailure)  $add
     * @param  (Closure(Shop): void)|null  $added
     */
    private function add(Product $product, Closure $add, ?Closure $added = null): RedirectResponse
    {
        try {
            // Before a draft is opened: opening spends it, and the person may
            // make room and press the button again. The write checks once more.
            $this->limits->guardShop($product);
            $shop = $add();
        } catch (PlanLimitReached $e) {
            Toast::warning($e->getMessage(), __('You have used all your shops on this product'));

            return back()->withErrors(['limit' => $e->getMessage()]);
        } catch (DuplicateShop) {
            return self::readAgain();
        }

        if ($shop instanceof DraftFailure) {
            return self::readAgain();
        }

        if ($added !== null) {
            $added($shop);
        }

        return back();
    }

    /** The form checks the page once more, which says what is the matter now. */
    private static function readAgain(): RedirectResponse
    {
        return back()->withErrors(['draft' => __('This page needs another check before it can be added.')]);
    }
}

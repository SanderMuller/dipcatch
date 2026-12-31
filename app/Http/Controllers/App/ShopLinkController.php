<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Shops\ProbeBudget;
use App\Enums\ScrapeStatus;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\ShopLinkRequest;
use App\Jobs\CheckShopPrice;
use App\Models\Shop;
use App\Support\UrlNormalizer;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use InvalidArgumentException;

/**
 * Repairs a shop's link when the product moved, and checks the price. The
 * same link saved again is a request to check it again.
 */
final class ShopLinkController extends Controller
{
    use ReadsOwnAccount;

    public function __invoke(ShopLinkRequest $request, string $product, string $shop, ProbeBudget $budget): RedirectResponse
    {
        $product = $this->ownProduct($request, $product);
        $shop = $this->ownShop($product, $shop);

        try {
            $url = UrlNormalizer::normalize(trim($request->safe()->nullableString('url') ?? ''));
        } catch (InvalidArgumentException) {
            return $this->say(__('That URL is not valid'));
        }

        $unchanged = UrlNormalizer::hash($url) === $shop->url_hash;

        if (! $unchanged && $this->isUsedByAnotherShop($shop, $url)) {
            return $this->say(__('Another shop for this product already uses that URL'));
        }

        // The same per-account page budget as adding a shop: without it a
        // script could make the server fetch without limit through this form.
        $retryAfter = $budget->spend($this->user($request));

        if ($retryAfter !== null) {
            return $this->say(__('You have checked too many links in the last minute. Try again in :seconds seconds.', ['seconds' => $retryAfter]));
        }

        if (! $unchanged) {
            $shop->updateUrl($url);
        }

        // Synchronous because the person is waiting on the new price. It also
        // bypasses ShouldBeUnique: a background recheck already holding the
        // per-offer lock would otherwise swallow this run.
        dispatch_sync(new CheckShopPrice($shop->refresh(), manual: true));

        // The check recomputes the cheapest offer itself, except when it gives
        // up early on a rate-limited host. The offer has no price from here on,
        // so without this the product would keep advertising the old one.
        $product->refresh()->recomputeCheapestShop();

        return $this->say($unchanged ? self::recheckResult($shop->refresh()) : self::newLinkResult($shop->refresh()));
    }

    private function isUsedByAnotherShop(Shop $shop, string $url): bool
    {
        return Shop::query()
            ->where('product_id', $shop->product_id)
            ->where('url_hash', UrlNormalizer::hash($url))
            ->whereKeyNot($shop->id)
            ->exists();
    }

    /**
     * What the check achieved. This message is the only place the page reports
     * it: the shops table shows a price, a stock badge and a check time, and
     * none of those say why a price is missing.
     */
    private static function recheckResult(Shop $shop): string
    {
        return match ($shop->last_status) {
            ScrapeStatus::Pending => __('The shop was too busy to read now, so the price follows with the next scheduled check.'),
            ScrapeStatus::Ok => __('Price re-checked'),
            default => __('No price could be read from this page. Check that the link opens the product itself.'),
        };
    }

    private static function newLinkResult(Shop $shop): string
    {
        return match ($shop->last_status) {
            // Still Pending means the check gave up before it read anything,
            // and a release does nothing on a sync dispatch, so nothing runs
            // again before the scheduled recheck.
            ScrapeStatus::Pending => __('Shop URL updated. The shop was too busy to read now, so the price follows with the next scheduled check.'),
            ScrapeStatus::Ok => __('Shop URL updated and price re-checked'),
            default => __('Shop URL updated, but no price could be read from the new page. Check that the link opens the product itself.'),
        };
    }

    private function say(string $message): RedirectResponse
    {
        Inertia::flash('message', $message);

        return back();
    }
}

<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Actions\Suggestions\SuggestShops;
use App\Enums\AiPromptPlace;
use App\Enums\WebDiscoveryState;
use App\Models\HiddenShop;
use App\Models\Product;
use App\Models\User;
use App\Models\WebDiscovery;
use App\Models\WebShopFinding;
use App\Services\BolFeed\BolCatalogRows;
use App\Services\ShopDiscovery\DiscoveryReach;
use App\Services\Suggestions\ShopSuggestion;
use App\Support\AffiliateLink;
use App\Support\PackLine;
use App\Support\PackSize;
use Illuminate\Support\Facades\Config;

/**
 * Other shops that sell a product: from the daily dataset and bol.com, and
 * from web discovery (specs/web-shop-discovery.md). No price here is stored:
 * adding a shop reads its page. `resources/js/types/add-shop.ts` has the
 * shapes (`ShopSuggestionsData`).
 */
final class ShopSuggestionsPresenter
{
    /**
     * @return array{
     *     catalogue: list<array<string, mixed>>,
     *     web: list<array<string, mixed>>,
     *     catalogueUsable: bool,
     *     discovery: array{running: bool, queuedAt: ?int, startedSecondsAgo: ?int},
     *     polling: array{fastEvery: int, fastFor: int, every: int, for: int},
     *     aiPrompt: ?array<string, string>
     * }
     */
    public static function of(Product $product, User $user): array
    {
        $suggest = app(SuggestShops::class);
        $searchesWeb = $user->wantsShopChecks();
        $discovery = $searchesWeb ? WebDiscovery::query()->find($product->id) : null;

        return [
            'catalogue' => array_map(self::catalogueRow(...), $suggest($product)),
            'web' => $searchesWeb ? array_values(WebShopFinding::shownFor($product)->map(static fn (WebShopFinding $finding): array => self::webRow($finding, $product))->all()) : [],
            // An empty or stale dataset is a problem on this side, not an
            // answer: the list then says nothing rather than "no shop sells this".
            'catalogueUsable' => $suggest->hasUsableCatalogue(),
            'discovery' => [
                'running' => $searchesWeb && self::isRunning($product, $discovery),
                // Tells one search from the next, so the list polls for the full time again.
                'queuedAt' => $discovery?->queued_at?->getTimestamp(),
                'startedSecondsAgo' => self::startedSecondsAgo($discovery),
            ],
            'polling' => [
                'fastEvery' => Config::integer('dipcatch.web_discovery.poll_fast_seconds'),
                'fastFor' => Config::integer('dipcatch.web_discovery.poll_fast_for_seconds'),
                'every' => Config::integer('dipcatch.web_discovery.poll_seconds'),
                'for' => Config::integer('dipcatch.web_discovery.poll_for_seconds'),
            ],
            'aiPrompt' => ! $searchesWeb && app(DiscoveryReach::class)->coversProduct($product)
                ? AiPromptPresenter::at(AiPromptPlace::ShopSuggestions, $user)
                : null,
        ];
    }

    /**
     * The dataset is in euros.
     *
     * @return array<string, mixed>
     */
    private static function catalogueRow(ShopSuggestion $suggestion): array
    {
        $size = PackSize::resolve($suggestion->size, authoritative: false, title: $suggestion->name);
        $price = PackLine::format($suggestion->price, 'EUR', $size);
        // bol.com's price includes its offers; the supermarket dataset has
        // only the regular price.
        $isBol = $suggestion->chain === BolCatalogRows::CHAIN;

        return [
            'chain' => $suggestion->chain,
            'externalId' => $suggestion->externalId,
            'shop' => [...ShopPresenter::name((string) parse_url($suggestion->url, PHP_URL_HOST)), 'name' => $suggestion->chainLabel],
            'hideName' => HiddenShop::displayName($suggestion->chainLabel),
            'title' => $suggestion->name,
            'unitPrice' => ShopPresenter::unitPriceOf($size, $suggestion->price, 'EUR'),
            'price' => $isBol ? __('bol.com price :price', ['price' => $price]) : __('dataset price :price', ['price' => $price]),
            'priceHint' => $isBol ? __('bol.com’s price at the last check') : __('Regular price from the daily dataset'),
            'trackable' => $suggestion->trackable,
            'checked' => $suggestion->checked,
            ...self::address($suggestion->url),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function webRow(WebShopFinding $finding, Product $product): array
    {
        $size = $finding->page_pack_quantity !== null && $finding->page_pack_unit !== null
            ? PackSize::of((float) $finding->page_pack_quantity, $finding->page_pack_unit)
            : null;
        $currency = $finding->page_currency ?? $product->currency;

        return [
            'id' => $finding->id,
            'shop' => ShopPresenter::name($finding->addHost()),
            'title' => $finding->page_title ?? $finding->search_title,
            'unitPrice' => $finding->page_price === null ? null : ShopPresenter::unitPriceOf($size, $finding->page_price, $currency),
            'price' => $finding->page_price === null ? null : __(':price when checked on :date', [
                'price' => PackLine::format($finding->page_price, $currency, $size),
                'date' => (string) ($finding->read_at ?? $finding->checked_at)?->isoFormat('D MMM'),
            ]),
            // A barcode match skips the second AI check, so it says so.
            'match' => $finding->matched_gtin !== null ? __('same barcode as your product') : __('same product, checked by AI'),
            'otherSize' => $finding->otherSizeNote($product),
            'viaKlarna' => $finding->isLead(),
            ...self::address($finding->add_url ?? $finding->url),
        ];
    }

    /**
     * @return array{url: string, open: array{href: string, rel: string}}
     */
    private static function address(string $url): array
    {
        return ['url' => $url, 'open' => ['href' => AffiliateLink::for($url), 'rel' => AffiliateLink::rel($url)]];
    }

    private static function isRunning(Product $product, ?WebDiscovery $discovery): bool
    {
        if ($discovery?->state === WebDiscoveryState::Queued || $discovery?->state === WebDiscoveryState::Running) {
            return true;
        }

        return WebShopFinding::query()->where('product_id', $product->id)->current($product)->whereNull('dismissed_at')->unfinished()->exists();
    }

    /**
     * Seconds since the search was queued, so the progress bar picks up where
     * it was after a reload. Null for a search queued longer ago than the list
     * is polled for, a night's re-check say: a bar near its end would claim it
     * is almost done.
     */
    private static function startedSecondsAgo(?WebDiscovery $discovery): ?int
    {
        if ($discovery?->queued_at === null) {
            return null;
        }

        $seconds = max(0, (int) $discovery->queued_at->diffInSeconds(now()));

        return $seconds < Config::integer('dipcatch.web_discovery.poll_for_seconds') ? $seconds : null;
    }
}

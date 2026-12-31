<?php declare(strict_types=1);

namespace App\Support;

use App\Actions\Suggestions\SuggestShops;
use App\Enums\WebFindingStatus;
use App\Models\HiddenShop;
use App\Models\Product;
use App\Models\ShopSuggestionDismissal;
use App\Models\ShopSuggestionVerdict;
use App\Models\User;
use App\Models\WebShopFinding;
use App\Services\ShopDiscovery\DiscoveryReach;
use App\Services\Suggestions\ShopSuggestion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentQueryBuilder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * Suggested shops across an account's products, for the dashboard. With
 * the AI shop check, the most likely matches come first; without it, any
 * suggestion, closest name first.
 *
 * Matching costs a catalogue scan per product, so at most {@see MATCHED}
 * products are matched (with the AI check, the ones with the most likely
 * stored matches first, then those tracked at the fewest shops) and the
 * rows are cached ({@see forUser()}). Listing sends nothing to Jev; a
 * product's own page asks for its answers.
 */
final readonly class DashboardSuggestions
{
    private const int PRODUCTS = 12;

    /** Rows per product, so one product with many shops cannot fill the list. */
    private const int ROWS_PER_PRODUCT = 3;

    /**
     * Products matched at most per render. A stored answer can name a shop
     * that is tracked by now or cannot be added, so some products give no
     * row; the ones after them take their place, up to this many.
     */
    private const int MATCHED = 30;

    private const int ROWS = 12;

    private const int CACHE_MINUTES = 10;

    /**
     * How long an older list is still shown, while a new one is made after
     * the response. Two days, so a daily visit does not wait for the matching.
     */
    private const int STALE_HOURS = 48;

    public function __construct(private SuggestShops $suggest) {}

    /**
     * The rows for the dashboard, cached: matching costs a catalogue scan
     * per product. The key changes when the account adds or removes a shop,
     * pauses a product, hides or shows a shop, dismisses, gets or loses a web
     * suggestion, or switches the AI check. After other changes (a title
     * edit, a new catalogue) a list older than {@see CACHE_MINUTES} minutes is
     * shown once more, up to {@see STALE_HOURS} hours, while a new one is made
     * after the response. {@see forget()} skips that.
     *
     * @return list<array{product: Product, shop: string, host: string, url: string, name: string, unitPrice: ?string, packPrice: ?string, checkedOn: ?CarbonImmutable, barcode: bool, chance: ?float, score: float, otherSize: ?string, viaKlarna: bool, findingId: ?int, chain: ?string, externalId: ?string}>
     */
    public function forUser(User $user): array
    {
        $cached = Cache::flexible(
            self::cacheKey($user),
            [self::CACHE_MINUTES * 60, self::STALE_HOURS * 3600],
            // Scalars only: the production store unserializes no objects, so
            // a model or a date comes back as an incomplete class.
            fn (): array => array_map(static fn (array $row): array => ['product' => $row['product']->id, 'checkedOn' => $row['checkedOn']?->toIso8601String()] + $row, $this->compute($user)),
        );

        $products = Product::query()
            ->with(['user', 'shops', 'cheapestShop'])
            ->whereKey(array_column($cached, 'product'))
            ->where('user_id', $user->id)
            ->where('active', true)
            ->get()
            ->keyBy('id');

        $rows = [];

        foreach ($cached as $row) {
            $product = $products->get($row['product']);

            if ($product instanceof Product) {
                $rows[] = ['product' => $product, 'checkedOn' => $row['checkedOn'] === null ? null : CarbonImmutable::parse($row['checkedOn'])] + $row;
            }
        }

        return $rows;
    }

    /** Lists the account's suggestions again on the next {@see forUser()}. */
    public static function forget(User $user): void
    {
        Cache::forget(self::cacheKey($user));
    }

    /** The parts of the account the cache key follows. */
    private static function cacheKey(User $user): string
    {
        $shops = DB::table('shops')
            ->join('products', 'products.id', '=', 'shops.product_id')
            ->where('products.user_id', $user->id)
            ->selectRaw('count(*) as shop_count, max(shops.created_at) as last_shop, count(distinct case when products.active then products.id end) as active_products')
            ->first();
        $products = Product::query()->where('user_id', $user->id)->select('id');
        $findings = WebShopFinding::query()
            ->whereIn('product_id', $products)
            ->toBase()
            ->selectRaw('count(dismissed_at) as dismissed, count(*) filter (where status = ?) as proposed, max(id) filter (where status = ?) as newest_proposed', [WebFindingStatus::Proposed->value, WebFindingStatus::Proposed->value])
            ->first();

        $fingerprint = [
            (array) $shops,
            HiddenShop::query()->where('user_id', $user->id)->orderBy('id')->pluck('id')->all(),
            ShopSuggestionDismissal::query()->whereIn('product_id', $products)->max('id'),
            (array) $findings,
            $user->wantsShopChecks(),
        ];

        // v3: rows name the dataset row, so the review dialog can dismiss it.
        return "dashboard-suggestions:v3:{$user->id}:" . hash('sha256', (string) json_encode($fingerprint));
    }

    /**
     * @return list<array{product: Product, shop: string, host: string, url: string, name: string, unitPrice: ?string, packPrice: ?string, checkedOn: ?CarbonImmutable, barcode: bool, chance: ?float, score: float, otherSize: ?string, viaKlarna: bool, findingId: ?int, chain: ?string, externalId: ?string}>
     */
    private function compute(User $user): array
    {
        $aiChecked = $user->wantsShopChecks();
        $ids = $this->productIds($user, $aiChecked);
        $products = Product::query()
            // Everything the matching reads per product, once for all of them.
            ->with(['user.hiddenShops', 'shops', 'cheapestShop', 'suggestionDismissals', ...($aiChecked ? ['suggestionVerdicts'] : [])])
            ->whereKey($ids)
            ->get()
            ->sortBy(static fn (Product $product): int|false => array_search($product->id, $ids, strict: true));

        $chances = $aiChecked ? self::storedChances($products) : [];
        $findings = $aiChecked ? WebShopFinding::shownForEach($products) : [];
        $rows = [];
        $filled = 0;

        foreach ($products as $product) {
            $productRows = $this->rowsFor($product, $findings[$product->id] ?? [], $chances);

            if ($productRows === []) {
                continue;
            }

            array_push($rows, ...$productRows);

            if (++$filled === self::PRODUCTS) {
                break;
            }
        }

        usort($rows, self::byLikelihood(...));

        return array_slice($rows, 0, self::ROWS);
    }

    /**
     * One row per shop for a product, the surer of the dataset and the web
     * row, at most {@see ROWS_PER_PRODUCT}, most likely first.
     *
     * @param  iterable<WebShopFinding>  $findings
     * @param  array<string, float>  $chances
     * @return list<array{product: Product, shop: string, host: string, url: string, name: string, unitPrice: ?string, packPrice: ?string, checkedOn: ?CarbonImmutable, barcode: bool, chance: ?float, score: float, otherSize: ?string, viaKlarna: bool, findingId: ?int, chain: ?string, externalId: ?string}>
     */
    private function rowsFor(Product $product, iterable $findings, array $chances): array
    {
        $productRows = [];

        foreach (($this->suggest)($product, verify: false) as $suggestion) {
            // One row per shop here, the best-ranked of its pack sizes.
            if ($suggestion->trackable) {
                $row = self::datasetRow($product, $suggestion, $chances);
                $productRows[$row['host']] ??= $row;
            }
        }

        foreach ($findings as $finding) {
            $row = self::webRow($product, $finding);

            if (($productRows[$row['host']]['chance'] ?? -1.0) < $row['chance']) {
                $productRows[$row['host']] = $row;
            }
        }

        $productRows = array_values($productRows);
        usort($productRows, self::byLikelihood(...));

        return array_slice($productRows, 0, self::ROWS_PER_PRODUCT);
    }

    /**
     * Most likely first: an AI answer before none, then the closer name.
     *
     * @param  array{chance: ?float, score: float, ...}  $a
     * @param  array{chance: ?float, score: float, ...}  $b
     */
    private static function byLikelihood(array $a, array $b): int
    {
        return ($b['chance'] ?? -1.0) <=> ($a['chance'] ?? -1.0) ?: $b['score'] <=> $a['score'];
    }

    /**
     * The products to match, in order, at most {@see MATCHED} of them.
     *
     * @return list<string>
     */
    private function productIds(User $user, bool $aiChecked): array
    {
        $ids = $aiChecked ? self::mostLikelyMatches($user) : [];

        $fill = self::eligible($user)
            ->whereNotIn('id', $ids)
            ->withCount('shops')
            ->orderBy('shops_count')
            ->latest('created_at')
            ->limit(self::MATCHED - count($ids))
            ->pluck('id')
            ->all();

        return [...$ids, ...array_values(array_filter($fill, is_string(...)))];
    }

    /**
     * Products with a stored AI answer at or above the accept line, most
     * likely first. The answers may be stale; matching them again drops those.
     *
     * @return list<string>
     */
    private static function mostLikelyMatches(User $user): array
    {
        $eligible = self::eligible($user)->select('id');

        $web = WebShopFinding::query()
            ->whereIn('product_id', $eligible)
            ->where('status', WebFindingStatus::Proposed)
            ->whereNull('dismissed_at')
            ->whereNotIn('host', HiddenShop::hostsOf($user))
            ->groupBy('product_id')
            ->selectRaw('product_id, max(second_chance) as chance')
            ->pluck('chance', 'product_id')
            ->all();

        $dataset = ShopSuggestionVerdict::query()
            ->whereIn('product_id', $eligible)
            ->where('same_chance', '>=', Config::float('dipcatch.shop_checks.accept_from'))
            ->groupBy('product_id')
            ->selectRaw('product_id, max(same_chance) as chance')
            ->pluck('chance', 'product_id')
            ->all();

        $best = [];

        foreach ([$web, $dataset] as $chances) {
            foreach ($chances as $productId => $chance) {
                $best[(string) $productId] = max($best[(string) $productId] ?? 0.0, is_numeric($chance) ? (float) $chance : 0.0);
            }
        }

        arsort($best);

        return array_slice(array_map(strval(...), array_keys($best)), 0, self::MATCHED);
    }

    /**
     * @return EloquentQueryBuilder<Product>
     */
    private static function eligible(User $user): EloquentQueryBuilder
    {
        return Product::query()
            ->where('user_id', $user->id)
            ->where('active', true)
            // The currency discovery searches the owner's country in.
            ->where('currency', DiscoveryReach::currencyFor($user) ?? '')
            ->has('shops');
    }

    /**
     * @param  EloquentCollection<int, Product>  $products
     * @return array<string, float>
     */
    private static function storedChances(EloquentCollection $products): array
    {
        $chances = [];

        foreach ($products->flatMap(static fn (Product $product): EloquentCollection => $product->suggestionVerdicts) as $verdict) {
            $chances["{$verdict->product_id}|{$verdict->chain}|{$verdict->external_id}"] = $verdict->same_chance;
        }

        return $chances;
    }

    /**
     * @param  array<string, float>  $chances
     * @return array{product: Product, shop: string, host: string, url: string, name: string, unitPrice: ?string, packPrice: ?string, checkedOn: ?CarbonImmutable, barcode: bool, chance: ?float, score: float, otherSize: ?string, viaKlarna: bool, findingId: ?int, chain: ?string, externalId: ?string}
     */
    private static function datasetRow(Product $product, ShopSuggestion $suggestion, array $chances): array
    {
        $size = PackSize::resolve($suggestion->size, authoritative: false, title: $suggestion->name, countsItems: $product->category?->department()->countsItems() === true);
        $unitPrice = $size?->unitPriceFor($suggestion->price);

        return [
            'product' => $product,
            'shop' => HiddenShop::displayName($suggestion->chainLabel),
            'host' => UrlNormalizer::normalizeHost((string) parse_url($suggestion->url, PHP_URL_HOST)),
            'url' => $suggestion->url,
            'name' => $suggestion->name,
            'unitPrice' => $unitPrice === null || $size === null ? null : MoneyFormatter::unitPrice($unitPrice, 'EUR') . ' ' . $size->label(),
            'packPrice' => PackLine::format($suggestion->price, 'EUR', $size),
            'checkedOn' => null,
            'barcode' => false,
            'otherSize' => null,
            'viaKlarna' => false,
            'findingId' => null,
            'chain' => $suggestion->chain,
            'externalId' => $suggestion->externalId,
            'chance' => $suggestion->checked ? ($chances["{$product->id}|{$suggestion->chain}|{$suggestion->externalId}"] ?? null) : null,
            'score' => $suggestion->score,
        ];
    }

    /**
     * @return array{product: Product, shop: string, host: string, url: string, name: string, unitPrice: ?string, packPrice: ?string, checkedOn: ?CarbonImmutable, barcode: bool, chance: float, score: float, otherSize: ?string, viaKlarna: bool, findingId: ?int, chain: ?string, externalId: ?string}
     */
    private static function webRow(Product $product, WebShopFinding $finding): array
    {
        $host = $finding->addHost();
        $size = $finding->page_pack_quantity !== null && $finding->page_pack_unit !== null
            ? PackSize::of((float) $finding->page_pack_quantity, $finding->page_pack_unit)
            : null;
        $currency = $finding->page_currency ?? $product->currency;
        $unitPrice = $finding->page_price === null ? null : $size?->unitPriceFor($finding->page_price);
        $chance = $finding->second_chance ?? 0.0;

        return [
            'product' => $product,
            'shop' => ShopNames::label($host),
            'host' => $host,
            'url' => $finding->add_url ?? $finding->url,
            'name' => $finding->page_title ?? $finding->search_title,
            'unitPrice' => $unitPrice === null || $size === null ? null : MoneyFormatter::unitPrice($unitPrice, $currency) . ' ' . $size->label(),
            'packPrice' => $finding->page_price === null ? null : PackLine::format($finding->page_price, $currency, $size),
            'checkedOn' => $finding->read_at ?? $finding->checked_at,
            'barcode' => $finding->matched_gtin !== null,
            'otherSize' => $finding->otherSizeNote($product),
            'viaKlarna' => $finding->isLead(),
            'findingId' => $finding->id,
            'chain' => null,
            'externalId' => null,
            'chance' => $chance,
            'score' => $chance,
        ];
    }
}

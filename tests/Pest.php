<?php declare(strict_types=1);

use App\Billing\CheckoutSession;
use App\Billing\CheckoutSessions;
use App\Billing\Plan;
use App\Console\Commands\MobileClientCommand;
use App\Enums\ProductDepartment;
use App\Enums\ScrapeStatus;
use App\Http\Mobile\MobileScope;
use App\Http\Web\Data\AiPrompt;
use App\Http\Web\ShopSuggestionsPresenter;
use App\Models\CheckjebonChain;
use App\Models\CheckjebonPrice;
use App\Models\PriceCheck;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Services\Google\GoogleAccessTokens;
use Carbon\CarbonImmutable;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Translation\PotentiallyTranslatedString;
use Inertia\Testing\AssertableInertia;
use Laravel\Cashier\Subscription;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Pest\Expectation;
use PHPUnit\Framework\Assert;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

use function Pest\Laravel\get;
use function Pest\Laravel\mock;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\put;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->tia()->locally();

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

/**
 * Assert that the value under test (a DateTimeInterface-like) has the same
 * UNIX timestamp as the expected value. Narrows the value to
 * `\Carbon\CarbonInterface` via assert() so PHPStan + Pest's template
 * inference don't trip on `?string`-typed Eloquent attributes.
 */
expect()->extend('toBeSameTimestampAs', function (DateTimeInterface $expected): Expectation {
    /** @var mixed $actual */
    $actual = $this->value;
    Assert::assertInstanceOf(DateTimeInterface::class, $actual);
    Assert::assertSame($expected->getTimestamp(), $actual->getTimestamp());

    return $this;
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * The config files DipCatch authors, read off disk so a new one is covered
 * without being added anywhere. Files a package or the framework skeleton
 * ships are left out: they carry knobs for drivers this app does not use.
 *
 * @return list<string> file names under `config/`
 */
function firstPartyConfigFiles(): array
{
    $shipped = [
        'app.php', 'auth.php', 'cache.php', 'cashier.php', 'database.php',
        'failed-job-monitor.php', 'filesystems.php', 'fortify.php', 'health.php',
        'logging.php', 'mail.php', 'octane.php', 'queue-insights.php', 'queue.php',
        'richter.php', 'sentry.php', 'services.php', 'session.php', 'webpush.php',
    ];

    // Off `__DIR__`, not `config_path()`: a dataset reads this before the
    // app boots.
    $files = array_map(basename(...), glob(__DIR__ . '/../config/*.php') ?: []);

    return array_values(array_diff($files, $shipped));
}

/**
 * Every string a page React renders gets from its controller, in order and one
 * per line, for `toContain()` on what a person reads. Shared props are left
 * out. To check one prop, use `$response->inertiaProps('name')`.
 *
 * @param  TestResponse<Response>  $response
 */
function propsText(TestResponse $response): string
{
    $props = $response->inertiaProps();
    Assert::assertIsArray($props);
    $props = Arr::except($props, ['appName', 'csrfToken', 'auth', 'errors', 'proPitch', 'aiOffer', 'bell', 'shoppingMenu', 'affiliateShops']);
    $text = [];

    array_walk_recursive(
        $props,
        static function (mixed $value) use (&$text): void {
            if (is_string($value)) {
                $text[] = $value;
            }
        },
    );

    return implode(PHP_EOL, $text);
}

/**
 * The other shops the product's owner sees on its page, as a new request
 * reads them.
 *
 * @return array{catalogue: list<array<string, mixed>>, web: list<array<string, mixed>>, catalogueUsable: bool, discovery: array{running: bool, queuedAt: ?int, startedSecondsAgo: ?int}, polling: array{fastEvery: int, fastFor: int, every: int, for: int}, aiPrompt: ?AiPrompt}
 */
function shopSuggestions(Product $product): array
{
    app()->forgetScopedInstances();
    $product = $product->fresh();
    Assert::assertInstanceOf(Product::class, $product);

    return ShopSuggestionsPresenter::of($product, $product->user()->sole());
}

/**
 * A page's prop that holds rows, such as `products.cards`, as an array of arrays.
 *
 * @return array<array<mixed>>
 */
function rowsOf(mixed $rows): array
{
    Assert::assertIsArray($rows);
    Assert::assertContainsOnlyArray($rows);

    return $rows;
}

/**
 * The product list, narrowed as its address says.
 *
 * @param  array<string, string|int>  $filters
 * @return TestResponse<Response>
 */
function productList(array $filters = []): TestResponse
{
    return get(route('app.products.index', $filters))->assertOk();
}

/**
 * The titles on the product list, in order. The line above a group reads as
 * its key between brackets, as in `[drop]`.
 *
 * @param  array<string, string|int>  $filters
 * @return list<string>
 */
function listedTitles(array $filters = []): array
{
    $titles = [];

    foreach (rowsOf(productList($filters)->inertiaProps('products.cards')) as $card) {
        $divider = data_get($card, 'divider.key');

        if (is_string($divider)) {
            $titles[] = "[{$divider}]";
        }

        Assert::assertIsString($card['title']);
        $titles[] = $card['title'];
    }

    return $titles;
}

/**
 * One product's card on the product list.
 *
 * @param  array<string, string|int>  $filters
 * @return array<mixed>
 */
function listedCard(string $title, array $filters = []): array
{
    $card = array_find(rowsOf(productList($filters)->inertiaProps('products.cards')), static fn (array $card): bool => $card['title'] === $title);
    Assert::assertIsArray($card, "No card for {$title}.");

    return $card;
}

/** One prop of the signed-in person's dashboard, as in `overview.drops`. */
function dashboardProp(string $key): mixed
{
    return get(route('app.dashboard'))->assertOk()->inertiaProps($key);
}

/**
 * The suggested shops on the signed-in person's dashboard, which load after
 * the page.
 *
 * @return array<mixed>
 */
function dashboardSuggestedShops(): array
{
    app()->forgetScopedInstances();
    $suggested = null;

    get(route('app.dashboard'))->assertInertia(static function (AssertableInertia $page) use (&$suggested): void {
        $page->loadDeferredProps(static function (AssertableInertia $loaded) use (&$suggested): void {
            $suggested = $loaded->toArray()['props']['suggestedShops'];
        });
    });
    Assert::assertIsArray($suggested);

    return $suggested;
}

/**
 * What a shop's page would be saved as, asked the way the add-shop form and
 * the add-product form ask it: without a product for a new one.
 *
 * @param  array<string, mixed>  $input
 * @return TestResponse<Response>
 */
function probeShop(string $url, ?Product $product = null, array $input = []): TestResponse
{
    return postJson(route('app.shop-probe'), ['url' => $url, 'product_id' => $product?->id, ...$input]);
}

/**
 * "Next" under the preview of a new product {@see probeShop()} gave.
 *
 * @param  TestResponse<Response>  $probe
 * @param  array<string, mixed>  $changed  What the person changed in the fields.
 * @return TestResponse<Response>
 */
function trackProbedProduct(TestResponse $probe, array $changed = []): TestResponse
{
    return post(route('app.products.store'), [
        'draft' => $probe->json('draft'),
        'title' => $probe->json('preview.title'),
        'image_url' => $probe->json('preview.imageUrl'),
        ...$changed,
    ]);
}

/**
 * A step of the wizard, for a product it saved.
 *
 * @return TestResponse<Response>
 */
function wizardStep(Product $product, int $step): TestResponse
{
    return get(route('app.products.create', ['product' => $product->id, 'step' => $step]))->assertOk();
}

/**
 * The price alert fields as a page sends them: as they were loaded, with
 * what the person changed.
 *
 * @param  TestResponse<Response>  $page  The edit page, or the wizard's last step.
 * @param  array<string, mixed>  $changed
 * @return array<string, mixed>
 */
function alertFields(TestResponse $page, array $changed = []): array
{
    $alert = $page->inertiaProps('alert');
    Assert::assertIsArray($alert);
    $packs = $alert['packs'] === [] ? $alert['pinnablePacks'] : $alert['packs'];

    return [
        'alert_state' => $alert['state'],
        'unit_price_target' => $alert['target'],
        'pack_shop_id' => $alert['packShopId'] ?? $packs[0]['shopId'] ?? null,
        'remove_target' => false,
        'alert_helper' => 'price',
        'alert_helper_value' => null,
        'kept_suggestion' => null,
        ...$changed,
    ];
}

/**
 * "Save changes" on the edit page.
 *
 * @param  array<string, mixed>  $changed  What the person changed in the fields.
 * @param  TestResponse<Response>|null  $page  The page as it was opened, to change the product in between.
 * @return TestResponse<Response>
 */
function saveProductForm(Product $product, array $changed = [], ?TestResponse $page = null): TestResponse
{
    $page ??= get(route('app.products.edit', $product))->assertOk();
    $form = $page->inertiaProps('product');
    Assert::assertIsArray($form);

    return put(route('app.products.update', $product), [
        'title' => $form['title'],
        'image_url' => $form['imageUrl'],
        'currency' => $form['currency'],
        'active' => $form['active'],
        'price_display' => $form['priceDisplay'],
        'category' => $form['category'],
        'loaded_category' => $form['category'],
        ...alertFields($page, $changed),
    ]);
}

/**
 * "Confirm: same product" under the preview {@see probeShop()} gave.
 *
 * @param  TestResponse<Response>  $probe
 * @return TestResponse<Response>
 */
function addProbedShop(Product $product, TestResponse $probe): TestResponse
{
    return post(route('app.products.shops.store', $product), ['draft' => $probe->json('draft')]);
}

/**
 * Every `href` under one selector. Scoped rather than page-wide: a marketing
 * page links the same routes from its header, its body and its footer, so a
 * whole-page assertion passes on the wrong one.
 *
 * @return list<string>
 */
function hrefsWithin(string $html, string $selector): array
{
    return new Crawler($html)->filter($selector)->each(
        static fn (Crawler $node): string => (string) $node->attr('href'),
    );
}

/**
 * Clear the Redis bucket a `ThrottleRequestsWithRedis` named limiter writes
 * to, for one throttle key (normally the client IP).
 *
 * `RateLimiter::clear()` does not reach this state. That facade talks to the
 * cache store (`array` under phpunit.xml.dist), while the middleware bypasses the
 * cache and drives an `Illuminate\Redis\Limiters\DurationLimiter` straight
 * on the Redis connection. So the counter lives in a real Redis server and
 * survives between test runs, which makes a throttle test fail with 429 on
 * its first request.
 *
 * The middleware key is `md5($limiterName . $key)`, or `"$limiterName:$key"`
 * when `ThrottleRequests::shouldHashKeys(false)` is set. That flag is a
 * protected static with no getter, so delete both forms.
 */
function clearRedisRateLimiter(string $limiterName, string $key = '127.0.0.1'): void
{
    Redis::connection()->del(
        // @phpstan-ignore disallowed.function (ThrottleRequests builds its key with md5(), so this has to match it)
        md5($limiterName . $key),
        $limiterName . ':' . $key,
    );
}

/**
 * Configure both social login providers with placeholder credentials.
 *
 * Set wholesale, not key by key: the local `.env` may carry its own values,
 * and a call that only overwrote one key would inherit the rest. Lives here
 * rather than in a test file because a function declared in one test file does
 * not exist for a `--filter` run of another.
 */
function configureSocialProviders(): void
{
    config()->set('services.google', [
        'client_id' => 'google-client-id',
        'client_secret' => 'google-client-secret',
        'redirect' => 'https://dipcatch.test/auth/google/callback',
    ]);

    config()->set('services.apple', [
        'client_id' => 'apple-client-id',
        'client_secret' => 'apple-client-secret',
        'redirect' => 'https://dipcatch.test/auth/apple/callback',
    ]);
}

/**
 * Wrap a JSON-LD payload in a minimal HTML document. The single source of
 * truth for the `<html><head><script type="application/ld+json">…</script>
 * </head></html>` shape used across adapter + Shops fixtures.
 */
function withJsonLd(string $jsonLd): string
{
    return "<html><head><script type=\"application/ld+json\">{$jsonLd}</script></head><body></body></html>";
}

/**
 * Build a single-Product JSON-LD page wrapped in HTML.
 */
function jsonLdPage(string $price = '50.00', string $currency = 'EUR', string $title = 'Test Item'): string
{
    $json = json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        'name' => $title,
        'offers' => [
            '@type' => 'Offer',
            'price' => $price,
            'priceCurrency' => $currency,
            'availability' => 'https://schema.org/InStock',
        ],
    ], JSON_THROW_ON_ERROR);

    return withJsonLd($json);
}

/**
 * Drive an `Illuminate\Contracts\Validation\ValidationRule` against a value
 * and return the collected error messages. Use in rule-unit tests:
 *
 *     expect(runRule(new MyRule(), 'attr', $value))->toBe([]);
 *
 * @return list<string>
 */
function runRule(
    ValidationRule $rule,
    string $attribute,
    mixed $value,
): array {
    $errors = [];
    $rule->validate(
        $attribute,
        $value,
        function (string $message, ?string $attribute = null) use (&$errors): PotentiallyTranslatedString {
            $errors[] = $message;

            return new PotentiallyTranslatedString($message, app('translator'));
        },
    );

    return $errors;
}

/**
 * Fake the AH mobile API as unreachable, so ah.nl flows exercise the
 * checkjebon-dataset fallback. Merge into a wider Http::fake via the
 * returned array.
 *
 * @return array<string, PromiseInterface>
 */
function ahApiDownFakes(): array
{
    return [
        'https://api.ah.nl/*' => Http::response('down', 500),
    ];
}

/**
 * Fake the AH GraphQL API serving a product (trimmed replica of the
 * `product` query answer, observed live 2026-11-20).
 *
 * The parameters keep the names of the old detail card: `$currentPrice` is
 * `priceV2.now` and `$priceBeforeBonus` is `priceV2.was`.
 *
 * @param  list<array{float, 'g'|'kg'|'ml'|'l'|'st'}>|false|null  $netContent
 * @return array<string, PromiseInterface>
 */
function ahApiProductFakes(string $currentPrice = '1.69', string $priceBeforeBonus = '2.19', bool $isBonus = true, string $title = "Lay's Naturel", ?string $salesUnitSize = '200 g', ?string $bonusStart = '2026-08-31', ?string $bonusEnd = '2026-09-06', ?string $bonusMechanism = 'VOOR 1.69', array|false|null $netContent = false): array
{
    // A product with no bonus has no discount at all, exactly as the live
    // API answers — the case where a finished bonus has to clear.
    $discount = $isBonus ? [
        'type' => 'Normal',
        'theme' => 'BONUS',
        'description' => $bonusMechanism,
        'segmentType' => 'AH',
        'promotionType' => 'NATIONAL',
        'availability' => ['startDate' => $bonusStart, 'endDate' => $bonusEnd],
    ] : null;

    $units = ['g' => 'Gram', 'kg' => 'Kilogram', 'ml' => 'Milliliter', 'l' => 'Liter', 'st' => 'Stuks'];

    return ahGraphqlProductFakes([
        'id' => 526381,
        'title' => $title,
        // Null is a product with no stated size, which must not count as
        // authoritative.
        'salesUnitSize' => $salesUnitSize,
        'imagePack' => [['medium' => ['url' => 'https://static.ah.nl/dam/product/test.webp']]],
        'availability' => ['isOrderable' => true],
        'priceV2' => [
            'now' => ['amount' => (float) $currentPrice],
            'was' => ['amount' => (float) $priceBeforeBonus],
            'discount' => $discount,
            'promotionLabel' => null,
        ],
        // False is no trade item, as a partial answer would have; null keeps
        // it with no net content, as AH answers for eggs. Each entry is
        // `[value, unit code]`, e.g. `[560, 'g']`.
        'tradeItem' => $netContent === false ? null : ['contents' => ['netContents' => $netContent === null ? null : array_map(
            fn (array $entry): string => number_format($entry[0], 1, '.', '') . ' ' . $units[$entry[1]],
            $netContent,
        )]],
    ]);
}

/**
 * @param  array<string, mixed>  $product
 * @return array<string, PromiseInterface>
 */
function ahGraphqlProductFakes(array $product): array
{
    return [
        'https://api.ah.nl/mobile-auth/v1/auth/token/anonymous' => Http::response([
            'access_token' => 'fake-token',
            'expires_in' => 604798,
        ]),
        'https://api.ah.nl/graphql' => Http::response(['data' => ['product' => $product]]),
    ];
}

/**
 * Trimmed replica of dirk.nl's product page: JSON-LD with the capitalized
 * `Price` key plus the Nuxt `__NUXT_DATA__` flat-array payload carrying
 * `packaging` (observed 2026-09-01).
 */
function dirkPage(
    string $price = '1.69',
    string $packaging = '150 g',
    string $productId = '115212',
    ?string $offerPrice = '1.69',
    string $offerStart = '2026-08-26',
    string $offerEnd = '2026-09-08',
    ?string $normalPrice = null,
): string {
    $jsonLd = json_encode([
        '@context' => 'http://schema.org/',
        '@type' => 'Product',
        'name' => 'Beemster Kaas extra belegen 48+ plakken',
        'offers' => ['@type' => 'Offer', 'priceCurrency' => 'EUR', 'Price' => (float) $price],
    ], JSON_THROW_ON_ERROR);

    // Flat devalue array: index 0 = root dict, values are indices.
    $records = [
        ['productId' => 1, 'headerText' => 2, 'packaging' => 3],
        $productId,
        'Beemster Kaas extra belegen 48+ plakken',
        $packaging,
    ];

    if ($offerPrice !== null) {
        $records[] = ['productId' => 1, 'offerPrice' => 5, 'startDate' => 6, 'endDate' => 7, 'normalPrice' => 8];
        $records[] = (float) $offerPrice;
        $records[] = $offerStart;
        $records[] = $offerEnd;
        $records[] = $normalPrice === null ? null : (float) $normalPrice;
    }

    $payload = json_encode($records, JSON_THROW_ON_ERROR);

    return '<html><head><script type="application/ld+json">' . $jsonLd . '</script></head>'
        . '<body><script type="application/json" id="__NUXT_DATA__">' . $payload . '</script></body></html>';
}

/**
 * Trimmed replica of a dirk.nl or dekamarkt.nl offers page: Nuxt offer
 * records with their disclaimer days, as instants at midnight UTC, and the
 * products each covers with their own offer price (observed 2026-10-24).
 *
 * @param  list<array{id: int, text?: ?string, listed?: string, headline?: string, start: string, end: string, products: list<array{0: int|string, 1: string, 2?: ?string, 3?: ?string}>}>  $offers  a product's optional own start and end, as DekaMarkt states them
 */
function nuxtOffersPage(array $offers): string
{
    $records = [['upcomingOffers' => 1], []];

    foreach ($offers as $offer) {
        $base = count($records);
        $records[1][] = $base;
        $productIndexes = [];
        // `startDate` is the day the offer is listed from; a weekend offer is
        // listed from Wednesday but runs from its disclaimer start, Friday.
        $records[] = [
            'offerId' => $base + 1,
            'textPriceSign' => $base + 2,
            'disclaimerStartDate' => $base + 3,
            'disclaimerEndDate' => $base + 4,
            'products' => $base + 5,
            'startDate' => $base + 6,
            'offerPrice' => $base + 7,
        ];
        $records[] = $offer['id'];
        $records[] = $offer['text'] ?? 'ACTIE_';
        $records[] = $offer['start'] . 'T00:00:00.000Z';
        $records[] = $offer['end'] . 'T00:00:00.000Z';
        $records[] = [];
        $records[] = ($offer['listed'] ?? $offer['start']) . 'T00:00:00.000Z';
        $records[] = isset($offer['headline']) ? (float) $offer['headline'] : null;

        foreach ($offer['products'] as $product) {
            $index = count($records);
            $productIndexes[] = $index;
            $records[] = array_filter([
                'productId' => $index + 1,
                'offerPrice' => $index + 2,
                'startDate' => isset($product[2]) ? $index + 3 : null,
                'endDate' => isset($product[3]) ? $index + 4 : null,
            ], fn (?int $value): bool => $value !== null);
            $records[] = $product[0];
            $records[] = (float) $product[1];
            $records[] = $product[2] ?? null;
            $records[] = $product[3] ?? null;
        }

        $records[$base + 5] = $productIndexes;
    }

    return '<html><body><script type="application/json" id="__NUXT_DATA__">' . json_encode($records, JSON_THROW_ON_ERROR) . '</script></body></html>';
}

/**
 * Trimmed replica of lidl.nl's product page: standard JSON-LD plus the Nuxt
 * `__NUXT_DATA__` flat-array payload where the product record's `price`
 * points at a price record whose `packaging.text` holds the pack size
 * (observed 2026-09-01).
 */
function lidlPage(
    string $price = '1.99',
    string $packaging = '370 g',
    int $productId = 10033095,
    ?string $validFrom = '-3 days',
    ?string $validUntil = '+3 days',
    ?string $secondWindowUntil = null,
    ?string $secondWindowFrom = null,
): string {
    $jsonLd = json_encode([
        '@context' => 'http://schema.org',
        '@type' => 'Product',
        'name' => "LAY'S",
        'offers' => [['@type' => 'Offer', 'price' => (float) $price, 'priceCurrency' => 'EUR', 'availability' => 'InStoreOnly']],
    ], JSON_THROW_ON_ERROR);

    // Flat devalue array: object values are indices into the same array.
    $records = [
        ['productId' => 1, 'price' => 2],
        $productId,
        ['price' => 3, 'packaging' => 4, 'currencyCode' => 6],
        (float) $price,
        ['text' => 5],
        $packaging,
        'EUR',
    ];

    // The offer period as Lidl states it: a stock-availability badge
    // ("Alleen in de winkel 31/08 - 06/09") with the timestamps beside it.
    if ($validFrom !== null && $validUntil !== null) {
        $base = count($records);
        $records[] = ['badges' => $base + 1, 'validFrom' => $base + 2, 'validUntil' => $base + 3];
        $records[] = [];
        $records[] = now()->modify($validFrom)->getTimestamp();
        $records[] = now()->modify($validUntil)->getTimestamp();
    }

    if ($secondWindowUntil !== null) {
        $base = count($records);
        $records[] = ['badges' => $base + 1, 'validFrom' => $base + 2, 'validUntil' => $base + 3];
        $records[] = [];
        $records[] = now()->modify($secondWindowFrom ?? $validFrom ?? '-3 days')->getTimestamp();
        $records[] = now()->modify($secondWindowUntil)->getTimestamp();
    }

    $payload = json_encode($records, JSON_THROW_ON_ERROR);

    return '<html><head><script type="application/ld+json">' . $jsonLd . '</script></head>'
        . '<body><script type="application/json" id="__NUXT_DATA__">' . $payload . '</script></body></html>';
}

/**
 * A product's page, as the signed-in account opens it.
 *
 * @param  array<string, string|int>  $query
 * @return TestResponse<Response>
 */
function openProductPage(Product $product, array $query = []): TestResponse
{
    return get(route('app.products.show', [$product, ...$query]))->assertOk();
}

/**
 * One shop's row in the comparison on a product page.
 *
 * @param  TestResponse<Response>  $page
 * @return array<mixed>
 */
function shopRowOn(TestResponse $page, string $host): array
{
    $rows = $page->inertiaProps('shops.rows');
    Assert::assertIsArray($rows);
    $row = Arr::first($rows, static fn (mixed $row): bool => is_array($row) && Arr::get($row, 'shop.host') === $host);
    Assert::assertIsArray($row, "No row for {$host}.");

    return $row;
}

/**
 * Chains as the dataset ships them, with the base URLs a product URL is
 * built from.
 *
 * @return array<string, array{0: string, 1: string}>
 */
function suggestionChains(): array
{
    return [
        'ah' => ['AH', 'https://www.ah.nl/producten/product/'],
        'dekamarkt' => ['DekaMarkt', 'https://www.dekamarkt.nl/boodschappen/x/x/x/'],
        'dirk' => ['Dirk', 'https://www.dirk.nl/boodschappen/x/x/x/'],
        'hoogvliet' => ['Hoogvliet', 'https://www.hoogvliet.com/product/'],
        'jumbo' => ['Jumbo', 'https://www.jumbo.com/producten/'],
        'lidl' => ['Lidl (via boodschaapje.nl)', 'https://boodschaapje.nl/product/'],
        'plus' => ['PLUS', 'https://www.plus.nl/product/'],
        'poiesz' => ['Poiesz', 'https://webwinkel.poiesz-supermarkten.nl/boodschappen/producten/'],
        'spar' => ['SPAR', 'https://www.spar.nl/'],
        'vomar' => ['Vomar', 'https://www.vomar.nl/producten/'],
    ];
}

function seedChains(?DateTimeInterface $refreshedAt = null): void
{
    foreach (suggestionChains() as $chain => [$label, $baseUrl]) {
        CheckjebonChain::query()->create([
            'chain' => $chain,
            'label' => $label,
            'base_url' => $baseUrl,
            'refreshed_at' => $refreshedAt ?? now(),
        ]);
    }
}

function seedRow(string $chain, string $name, ?string $size, string $price = '1.00', ?DateTimeInterface $refreshedAt = null, ?string $link = null, ?string $ean = null): CheckjebonPrice
{
    $externalId = $link ?? ($chain . '-' . hash('xxh128', $name));

    if ($refreshedAt instanceof DateTimeInterface) {
        // As an import does: the chain carries the date of its prices.
        CheckjebonChain::query()->where('chain', $chain)->update(['refreshed_at' => $refreshedAt]);
    }

    return CheckjebonPrice::query()->create([
        'supermarket' => $chain,
        'external_id' => $externalId,
        'name' => $name,
        'size' => $size,
        'price' => $price,
        'link' => $externalId,
        'ean' => $ean,
        'refreshed_at' => $refreshedAt ?? now(),
    ]);
}

/** A bol.com Catalog API answer for one product with its best offer.
 * @return array<string, string|array<string, float|string>> */
function bolProductJson(string $ean, string $title, string $id, float $price): array
{
    $slug = strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $title));

    return [
        'ean' => $ean,
        'bolProductId' => $id,
        'title' => $title,
        'url' => "https://www.bol.com/nl/nl/p/{$slug}/{$id}/",
        'offer' => ['price' => $price, 'deliveryDescription' => 'Morgen in huis'],
    ];
}

function fakeBolApi(array $routes): void
{
    Http::fake(['login.bol.com/*' => Http::response(['access_token' => 'token', 'token_type' => 'Bearer', 'expires_in' => 299])] + $routes);
}

/**
 * Trimmed replica of a Poiesz webshop product page: no JSON-LD at all, only
 * the Nuxt `__NUXT_DATA__` flat-array payload whose product record carries
 * price, name, image, pack description and EAN (observed 2026-09-01), and
 * the offer fields `promotion`, `promotionLabel` and `strikeThroughPrice`
 * (observed 2026-10-04). Index 0 is the product; a recommended product rides
 * along at index 1 to prove the id in the URL decides.
 */
function poieszPage(
    string $price = '1.99',
    string $packageDescription = '120.00 Gram',
    string $productId = '278550',
    string $ean = '5060503500747',
    ?string $strikeThroughPrice = null,
    ?string $promotionLabel = null,
    ?bool $promotion = null,
    ?float $volumeCe = null,
    ?string $unitId = null,
): string {
    $record = ['id' => 2, 'name' => 3, 'image' => 4, 'price' => 5, 'packageDescription' => 6, 'ean' => 7, 'strikeThroughPrice' => 12, 'promotion' => 13, 'promotionLabel' => 14];

    if ($volumeCe !== null) {
        $record += ['volumeCe' => 15, 'unitId' => 16];
    }

    $payload = json_encode([
        $record,
        ['id' => 8, 'name' => 9, 'image' => 4, 'price' => 10, 'packageDescription' => 6, 'ean' => 11],
        $productId,
        "Ella's Kitchen Aardbeien met Appel 4+ Mnd.",
        'https://images.poiesz-supermarkten.nl/artikelen/278550.jpg',
        (float) $price,
        $packageDescription,
        $ean,
        '503642',
        'Zwitsal Shampoo',
        4.29,
        '8710447318539',
        $strikeThroughPrice === null ? null : (float) $strikeThroughPrice,
        $promotion ?? $promotionLabel !== null,
        $promotionLabel,
        $volumeCe,
        $unitId,
    ], JSON_THROW_ON_ERROR);

    return '<html><body><script type="application/json" id="__NUXT_DATA__">' . $payload . '</script></body></html>';
}

/**
 * Trimmed replica of the Poiesz offers feed behind /aanbiedingen: offers
 * grouped in categories, each with its period and the ids of the products
 * it covers. `validUntil` is the midnight after the last day (observed
 * 2026-10-04).
 *
 * @param  list<array{productIDs: list<int>, validFrom?: ?string, validUntil?: ?string}>  $offers
 * @return array<string, mixed>
 */
function poieszOffers(array $offers): array
{
    return [
        'validFrom' => '2026-10-04T00:00:00',
        'validUntil' => '2026-10-11T00:00:00',
        'categories' => [[
            'id' => 11782,
            'name' => 'Zuivel',
            'offers' => array_map(static fn (array $offer): array => [
                'validFrom' => '2026-10-04T00:00:00',
                'validUntil' => '2026-10-11T00:00:00',
                ...$offer,
            ], $offers),
        ]],
    ];
}

/**
 * Trimmed replica of a vomar.nl product page: a Nuxt 2 app whose SSR state
 * lives in a minified `window.__NUXT__` IIFE, so the product fields sit in
 * a `productDetails:{…}` object literal. Passing null for the description
 * reproduces a value the minifier hoisted into an IIFE parameter, which the
 * adapter must not read as a name (observed 2026-09-01).
 */
function vomarPage(string $price = '2.39', ?string $description = 'Aardappelgratin Kaas', string $articleNumber = '119614', string $ean = '8718989087319'): string
{
    $name = $description === null ? 'T' : '"' . $description . '"';

    $state = 'window.__NUXT__=(function(a,b,d,T){return {layout:a,data:[{productDetails:{'
        . 'id:"5ab39d03-f524-4daf-9011-a13ce60aa4d8",articleNumber:' . $articleNumber . ','
        . 'description:' . $name . ',contents:"500",unit:"gram",price:' . $price . ',inWebshop:d,'
        . 'primaryEan:"' . $ean . '",brand:b,labels:[],'
        . 'images:[{fileName:"product-images\u002F21070f17-ce64-430b-ae24-ef8572a67a37.png",imageType:a}]'
        . '}}]}}("x","y",true,"Vomar Ontbijtkoek"));';

    return '<html><body><h1> Ontbijtkoek </h1><script>' . $state . '</script></body></html>';
}

/**
 * Trimmed replica of a dekamarkt.nl product page: the Nuxt `__NUXT_DATA__`
 * flat-array payload with a product record (headerText, packaging, images)
 * and a price record (normalPrice, offerPrice and the offer window), both
 * keyed by productId. Its JSON-LD carries no product data (observed
 * 2026-09-01), so a page without the payload has nothing to fall back on.
 */
function dekaMarktPage(
    string $normalPrice = '1.95',
    ?string $offerPrice = '1.59',
    string $productId = '126549',
    ?string $offerStart = '-1 day',
    ?string $offerEnd = '+6 days',
    ?string $conflictingPrice = null,
    ?string $secondWindowEnd = null,
): string {
    $records = [
        ['productId' => 1, 'headerText' => 2, 'packaging' => 3, 'images' => 4],
        $productId,
        'Knorr Kruidenmix airfryer knoflook kip',
        '70 g',
        [5],
        ['image' => 6, 'mainImage' => 7],
        'artikelen/492657_2026-08-25_14-04-01-473_57ec706c.png',
        true,
        [
            'productId' => 1,
            'normalPrice' => 9,
            'offerPrice' => 10,
            'startDate' => 11,
            'endDate' => 12,
        ],
        (float) $normalPrice,
        $offerPrice === null ? null : (float) $offerPrice,
        $offerStart === null ? null : now()->modify($offerStart)->toIso8601String(),
        $offerEnd === null ? null : now()->modify($offerEnd)->toIso8601String(),
    ];

    if ($conflictingPrice !== null) {
        // A second price record for the same article, stating another price.
        $records[] = ['productId' => 1, 'normalPrice' => count($records) + 1];
        $records[] = (float) $conflictingPrice;
    }

    if ($secondWindowEnd !== null) {
        // A second record pricing the same as the first, but stating a
        // different offer period — the case with no basis to pick one.
        $base = count($records);
        $records[] = [
            'productId' => 1,
            'normalPrice' => $base + 1,
            'offerPrice' => $base + 2,
            'startDate' => $base + 3,
            'endDate' => $base + 4,
        ];
        $records[] = (float) $normalPrice;
        $records[] = $offerPrice === null ? null : (float) $offerPrice;
        $records[] = $offerStart === null ? null : now()->modify($offerStart)->toIso8601String();
        $records[] = now()->modify($secondWindowEnd)->toIso8601String();
    }

    $payload = json_encode($records, JSON_THROW_ON_ERROR);

    return '<html><body><script type="application/json" id="__NUXT_DATA__">' . $payload . '</script></body></html>';
}

/**
 * A DekaMarkt page whose offer window is stated with the exact timestamps a
 * captured page uses — an Amsterdam offset, not the test clock's own zone.
 */
function dekaMarktPageWithWindow(string $start, string $end): string
{
    $page = dekaMarktPage();

    return str_replace(
        [json_encode(now()->modify('-1 day')->toIso8601String(), JSON_THROW_ON_ERROR), json_encode(now()->modify('+6 days')->toIso8601String(), JSON_THROW_ON_ERROR)],
        [json_encode($start, JSON_THROW_ON_ERROR), json_encode($end, JSON_THROW_ON_ERROR)],
        $page,
    );
}

/**
 * Trimmed replica of a spar.nl product page: JSON-LD carrying the price,
 * name, GTIN and an HTML-escaped brand, plus the offer subtitle that holds
 * the pack size the JSON-LD omits (observed 2026-09-02).
 */
function sparPage(string $price = '2.45', ?string $packSize = '200 Gram', ?string $priceValidUntil = null): string
{
    $jsonLd = json_encode([
        '@context' => 'http://www.schema.org/',
        '@type' => 'Product',
        'name' => 'Lay&#39;s chips naturel',
        'gtin13' => '8710398526014',
        'image' => 'https://www.spar.nl/media/lays.png',
        'offers' => array_filter(['@type' => 'Offer', 'price' => $price, 'priceCurrency' => 'EUR', 'availability' => 'https://schema.org/InStock', 'priceValidUntil' => $priceValidUntil], fn (?string $value): bool => $value !== null),
    ], JSON_THROW_ON_ERROR);

    $subtitle = $packSize === null ? '' : '<h2 class="c-offer__subtitle">' . $packSize . '</h2>';

    return '<html><head><script type="application/ld+json">' . $jsonLd . '</script></head>'
        . '<body>' . $subtitle . '<div id="product-offer"></div>'
        . '<p class="spar-paragraph__14-400">125 Gram</p></body></html>';
}

/**
 * Trimmed replica of an aldi.nl product page: the Next.js `__NEXT_DATA__`
 * payload, whose product record sits in a nested JSON string of API
 * responses keyed `PRODUCT_DETAIL_GET` (observed 2026-09-02).
 *
 * @param  list<array<string, mixed>>|null  $products  Overrides the single default product.
 */
function aldiPage(
    string $price = '2.49',
    string $slug = 'granola-91244024',
    ?string $validFrom = '-1 day',
    ?string $validUntil = '+6 days',
    bool $available = true,
    ?array $products = null,
    ?string $strikePrice = null,
    array $promotionPrices = [],
): string {
    $currentPrice = ['priceValue' => (float) $price];

    if ($strikePrice !== null) {
        $currentPrice['strikePrice'] = ['strikePriceValue' => (float) $strikePrice];
    }

    if ($validFrom !== null && $validUntil !== null) {
        $currentPrice['validFrom'] = now()->modify($validFrom)->getTimestamp();
        $currentPrice['validUntil'] = now()->modify($validUntil)->getTimestamp();
    }

    $products ??= [[
        'objectID' => '91244024',
        'name' => 'Granola',
        'productSlug' => $slug,
        'assets' => [
            ['type' => 'gallery', 'url' => 'https://s7g10.scene7.com/is/image/aldinord/variant_1244026'],
            ['type' => 'primary', 'url' => 'https://s7g10.scene7.com/is/image/aldinord/91244024_week37'],
        ],
        'brandName' => 'JORDANS',
        'salesUnit' => '500 g',
        'isAvailable' => $available,
        'currentPrice' => $currentPrice,
        'promotionPrices' => $promotionPrices,
    ]];

    $apiData = json_encode([
        ['PAGE_MGNL_GET', ['req' => [], 'res' => []]],
        ['PRODUCT_DETAIL_GET', ['req' => ['locale' => 'nl'], 'res' => ['products' => $products]]],
    ], JSON_THROW_ON_ERROR);

    $nextData = json_encode([
        'props' => ['pageProps' => ['apiData' => $apiData]],
        'page' => '/product-detail/[product]',
    ], JSON_THROW_ON_ERROR);

    return '<html><body><script id="__NEXT_DATA__" type="application/json">' . $nextData . '</script></body></html>';
}

/**
 * One entry of an aldi.nl `promotionPrices` list: next campaign's price,
 * listed before it starts (observed 2026-10-24).
 *
 * @return array<string, mixed>
 */
function aldiPromotionPrice(string $price, string $from = '+2 days', string $until = '+8 days', ?string $strikePrice = null, ?string $promoText = null): array
{
    return array_filter([
        'validFrom' => now()->modify($from)->getTimestamp(),
        'validUntil' => now()->modify($until)->getTimestamp(),
        'priceValue' => (float) $price,
        'strikePrice' => $strikePrice === null ? null : ['strikePriceValue' => (float) $strikePrice],
        'priceTagLabels' => $promoText === null ? null : ['promoText1' => $promoText],
    ], fn (mixed $value): bool => $value !== null);
}

/**
 * Trimmed replica of a dierapotheker.nl product page: the `#product-data`
 * element the shop's own analytics reads, the quantity-discount table whose
 * "vanaf 2" row holds the page's only `itemprop="price"`, and the
 * `view_item` payload that names the variant (observed 2026-09-02).
 */
function dierapothekerPage(
    string $price = '52.95',
    string $tierPrice = '51.9',
    ?string $variant = 'Navulling 3 x 48 ml',
    string $availability = 'https://schema.org/InStock',
): string {
    $viewItem = $variant === null ? '' : 'dataLayer.push(' . json_encode([
        'event' => 'view_item',
        'ecommerce' => ['currency' => 'EUR', 'value' => (float) $price, 'items' => [[
            'item_name' => 'Feliway Verdamper kat',
            'price' => (float) $price,
            'item_variant' => $variant,
        ]]],
    ], JSON_THROW_ON_ERROR) . ');';

    return '<html><body>'
        . '<div itemscope itemtype="https://schema.org/Product">'
        . '<meta itemprop="name" content="Feliway Verdamper kat">'
        . '<meta itemprop="gtin13" content="3411112291649">'
        . '<div itemprop="offers" itemscope itemtype="https://schema.org/Offer">'
        . '<meta itemprop="priceCurrency" content="">'
        . '<meta itemprop="price" content="' . $tierPrice . '">vanaf <span>2</span>'
        . '</div></div>'
        . '<div id="product-data" data-product-number="9658" data-name="Feliway Verdamper Kat"'
        . ' data-image="https://www.dierapotheker.nl/media/feliway.jpg" data-sku="9658"'
        . ' data-currency="EUR" data-price="' . $price . '" data-availability="' . $availability . '"></div>'
        . '<script>' . $viewItem . '</script>'
        . '</body></html>';
}

/**
 * Give a user a Cashier subscription row. Stripe is never called in the
 * suite — these rows are what the entitlement layer reads, so they are how
 * a plan state is set up.
 */
/**
 * A shop page serving a JSON-LD offer, plus the robots.txt the fetcher reads
 * first. Shared: both the web app and the MCP tools probe through it.
 *
 * @return array<string, mixed>
 */
function fakeJsonLdOffer(string $url = 'https://shop.example.com/p/1', string $price = '50.00', string $currency = 'EUR', string $name = 'Demo Item'): array
{
    $host = parse_url($url, PHP_URL_HOST) ?: 'shop.example.com';
    $json = json_encode([
        '@type' => 'Product',
        'name' => $name,
        'image' => 'https://shop.example.com/img.jpg',
        'offers' => [
            '@type' => 'Offer',
            'price' => $price,
            'priceCurrency' => $currency,
            'availability' => 'https://schema.org/InStock',
        ],
    ], JSON_THROW_ON_ERROR);

    return [
        "https://{$host}/robots.txt" => Http::response('', 404),
        $url => Http::response(withJsonLd($json), 200, ['Content-Type' => 'text/html']),
    ];
}

function subscribeUser(
    User $user,
    string $status = 'active',
    ?CarbonImmutable $endsAt = null,
    ?CarbonImmutable $trialEndsAt = null,
): Subscription {
    // Cashier creates the Stripe customer before the subscription, so a
    // subscription without one cannot exist. Tests that skipped it made
    // the billing portal look unreachable for a real subscriber.
    if ($user->stripe_id === null) {
        $user->forceFill(['stripe_id' => 'cus_' . Str::random(14)])->save();
    }

    $subscription = Subscription::factory()->create([
        'user_id' => $user->id,
        'type' => Plan::SUBSCRIPTION_TYPE,
        'stripe_status' => $status,
        'stripe_price' => 'price_pro',
        'quantity' => 1,
        'trial_ends_at' => $trialEndsAt,
        'ends_at' => $endsAt,
    ]);
    Assert::assertInstanceOf(Subscription::class, $subscription);

    return $subscription;
}

/**
 * Everything Stripe needs before `BillingGate` will let the app sell. The
 * webhook secret is on the list because without it every webhook is
 * refused, so a completed payment would never become a subscription.
 */
function configureStripe(): void
{
    config()->set('cashier.key', 'pk_test_1');
    config()->set('cashier.secret', 'sk_test_1');
    config()->set('cashier.webhook.secret', 'whsec_1');
    config()->set('plans.stripe.pro_price_id', 'price_1');
    config()->set('plans.enabled');
}

/**
 * A full systemone answer: the given department probabilities, the given leaf
 * probabilities per department, and an even spread for every other leaf
 * question so each real department is scorable.
 *
 * @param  array<string, float>  $departments
 * @param  array<string, array<string, float>>  $leaves
 * @param  array<string, float>  $trackingIdea  Left out of the answer when empty.
 * @return array<string, mixed>
 */
function typesafeAnswer(array $departments, array $leaves = [], array $trackingIdea = []): array
{
    $answers = [
        'department' => ['type' => 'choice', 'choice' => array_key_first($departments), 'probabilities' => $departments, 'confidence' => 0.5],
    ];

    foreach (ProductDepartment::real() as $department) {
        $probabilities = $leaves[$department->value] ?? null;

        if ($probabilities === null) {
            $count = count($department->categories());
            $probabilities = [];

            foreach ($department->categories() as $category) {
                $probabilities[$category->leafKey()] = round(1 / $count, 4);
            }
        }

        $answers['leaf_' . $department->value] = [
            'type' => 'choice',
            'choice' => array_key_first($probabilities),
            'probabilities' => $probabilities,
            'confidence' => 0.5,
        ];
    }

    if ($trackingIdea !== []) {
        $answers['tracking_idea'] = ['type' => 'choice', 'choice' => array_key_first($trackingIdea), 'probabilities' => $trackingIdea, 'confidence' => 0.5];
    }

    return ['model' => 'jev-latest', 'answers' => $answers, 'usage' => ['input_tokens' => 1200, 'output_tokens' => 90]];
}

/**
 * Price checks for a shop in one INSERT: a factory call per row is slow for a
 * 90-day history. It fires no model events, so it does not clear the cached
 * price verdict: add a later check with the factory.
 *
 * @param  list<array<string, mixed>>  $rows  Each needs `price` and `checked_at`; the rest defaults to a good reading.
 */
function insertPriceChecks(Shop $shop, array $rows): void
{
    PriceCheck::query()->insert(array_map(fn (array $row): array => $row + [
        'shop_id' => $shop->id,
        'currency' => 'EUR',
        'in_stock' => true,
        'status' => ScrapeStatus::Ok->value,
    ], $rows));
}

/**
 * One reading a day at the usual price for `$days` days, then one at the
 * shop's current price an hour ago. Each holds the shop's pack size, as a
 * check stores it.
 */
function priceHistory(Shop $shop, string $usualPrice, int $days = 40): void
{
    $size = ['pack_quantity' => $shop->pack_quantity, 'pack_unit' => $shop->pack_unit];
    $rows = array_map(fn (int $daysAgo): array => ['price' => $usualPrice, 'checked_at' => now()->subDays($daysAgo)] + $size, range($days, 1));
    $rows[] = ['price' => $shop->current_price, 'checked_at' => now()->subHour()] + $size;

    insertPriceChecks($shop, $rows);
}

/** The client the mobile app signs in with. */
function mobileClient(): Client
{
    test()->artisan('dipcatch:mobile-client')->assertSuccessful();
    $client = Client::query()->where('name', MobileClientCommand::CLIENT_NAME)->sole();
    Config::set('dipcatch.mobile.oauth_client_id', $client->getKey());

    return $client;
}

/**
 * @param  array<string, string>  $overrides
 */
function mobileAuthorizeUrl(Client $client, array $overrides = []): string
{
    return '/oauth/authorize?' . http_build_query([
        'client_id' => $client->getKey(),
        'redirect_uri' => MobileClientCommand::REDIRECT_URI,
        'response_type' => 'code',
        'scope' => MobileScope::NAME,
        'state' => 'state-1',
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', str_repeat('v', 64), true)), '+/', '-_'), '='),
        'code_challenge_method' => 'S256',
        ...$overrides,
    ]);
}

/** Acts with a token for the app's scope, on a new account unless one is given. */
function mobileUser(?User $user = null): User
{
    $user ??= User::factory()->create();
    Passport::actingAs($user, [MobileScope::NAME]);

    return $user;
}

/**
 * An RSA key made for this test run only.
 *
 * @return array{private: string, public: string}
 */
function googleKeyPair(): array
{
    static $pair = null;

    if ($pair === null) {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        assert($key instanceof OpenSSLAsymmetricKey);
        openssl_pkey_export($key, $private);
        $details = openssl_pkey_get_details($key);
        assert(is_string($private) && is_array($details) && is_string($details['key']));
        $pair = ['private' => $private, 'public' => $details['key']];
    }

    return $pair;
}

/** A Google service account key as the environment holds one, signed with the run's own key. */
function googleServiceAccountKey(string $name, string $keyId = 'key-1'): string
{
    return base64_encode(json_encode([
        'project_id' => 'dipcatch-test',
        'client_email' => "{$name}@dipcatch-test.iam.gserviceaccount.com",
        'private_key' => googleKeyPair()['private'],
        'private_key_id' => $keyId,
    ], JSON_THROW_ON_ERROR));
}

/** Google Play billing wired up, and the sale open. */
function configurePlayBilling(): void
{
    configureStripe();
    config()->set('android.package_name', 'eu.dipcatch.app');
    config()->set('android.play_billing.service_account', googleServiceAccountKey('play'));
    config()->set('android.play_billing.enabled', true);
}

function playPurchasesUrl(string $path): string
{
    return "https://androidpublisher.googleapis.com/androidpublisher/v3/applications/eu.dipcatch.app/purchases/{$path}";
}

/**
 * A purchase as Google describes it: active, paid for a month and not yet
 * acknowledged, unless told otherwise.
 *
 * @param  array<string, mixed>  $lineItem
 * @param  array<string, mixed>  $purchase
 * @return array<string, mixed>
 */
function playPurchase(string $state = 'ACTIVE', array $lineItem = [], array $purchase = []): array
{
    return [
        'kind' => 'androidpublisher#subscriptionPurchaseV2',
        'subscriptionState' => "SUBSCRIPTION_STATE_{$state}",
        'acknowledgementState' => 'ACKNOWLEDGEMENT_STATE_PENDING',
        'lineItems' => [[
            'productId' => 'pro',
            'expiryTime' => now()->addMonth()->toIso8601ZuluString('millisecond'),
            'latestSuccessfulOrderId' => 'GPA.1111-2222-3333-44444',
            'autoRenewingPlan' => ['autoRenewEnabled' => true],
            'offerDetails' => ['basePlanId' => 'monthly'],
            ...$lineItem,
        ]],
        ...$purchase,
    ];
}

/**
 * Google Play, holding the given purchases by token.
 *
 * @param  array<string, array<string, mixed>>  $purchases
 */
function fakePlay(array $purchases, int $unknownStatus = 404, int $acknowledgeStatus = 200, int $cancelStatus = 200): void
{
    Http::swap(new HttpFactory());
    Http::preventStrayRequests();
    Http::fake(static function (HttpRequest $request) use ($purchases, $unknownStatus, $acknowledgeStatus, $cancelStatus): PromiseInterface {
        if ($request->url() === GoogleAccessTokens::TOKEN_URL) {
            return Http::response(['access_token' => 'google-token', 'expires_in' => 3600]);
        }

        if ($request->method() === 'POST') {
            return Http::response(status: str_ends_with($request->url(), ':acknowledge') ? $acknowledgeStatus : $cancelStatus);
        }

        $purchase = $purchases[rawurldecode(basename($request->url()))] ?? null;

        return $purchase === null ? Http::response(['error' => ['code' => $unknownStatus]], $unknownStatus) : Http::response($purchase);
    });
}

function assertNotAcknowledged(): void
{
    Http::assertNotSent(static fn (HttpRequest $request): bool => str_ends_with($request->url(), ':acknowledge'));
}

/** Stripe's answer about the Checkout session the account left. */
function fakeCheckoutSession(?string $status, bool $expireFails = false, ?string $statusAfterFailure = null): CheckoutSessions
{
    $sessions = new class ($status, $expireFails, $statusAfterFailure ?? $status) extends CheckoutSessions {
        /** @var list<string> */
        public array $expired = [];

        public function __construct(private ?string $status, private readonly bool $expireFails, private readonly ?string $statusAfterFailure) {}

        public function find(string $sessionId): ?CheckoutSession
        {
            return $this->status === null ? null : new CheckoutSession($this->status, url: null);
        }

        public function expire(string $sessionId): void
        {
            if ($this->expireFails) {
                $this->status = $this->statusAfterFailure;

                throw new RuntimeException('Stripe is down.');
            }

            $this->expired[] = $sessionId;
        }
    };
    app()->instance(CheckoutSessions::class, $sessions);

    return $sessions;
}

/**
 * Drives the whole enable flow without a real authenticator app.
 */
function fakeTotpProvider(string $secret = 'CMN5TSOG355MJ55R', bool $codeIsValid = true): void
{
    mock(TwoFactorAuthenticationProvider::class)
        ->shouldReceive('generateSecretKey')->andReturn($secret)
        ->shouldReceive('qrCodeUrl')->andReturn('otpauth://totp/Dipcatch?secret=' . $secret)
        ->shouldReceive('verify')->andReturn($codeIsValid);
}

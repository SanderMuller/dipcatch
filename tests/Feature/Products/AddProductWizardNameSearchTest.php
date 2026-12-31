<?php declare(strict_types=1);

use App\Billing\Entitlements;
use App\Models\CheckjebonChain;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Models\WebSearch;
use App\Services\BolApi\BolCatalogClient;
use App\Services\ProductSearch\NameSearchVerdict;
use App\Services\ShopDiscovery\SerperProvider;
use App\Services\TypeSafe\NameSearchQuestion;
use App\Services\TypeSafe\TypeSafeClient;
use App\Support\UrlNormalizer;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

beforeEach(function (): void {
    Cache::flush();
    Http::preventStrayRequests();
    config()->set('services.serper.key', 'test-key');
    config()->set('dipcatch.web_discovery.enabled', true);
    seedChains();
});

/** A readable product page at the URL, and the routes the probe asks for around it. */
function nameSearchShopPage(string $url = 'https://shop.example.com/p/1', int $status = 200): array
{
    $json = json_encode([
        '@type' => 'Product',
        'name' => 'Demo Pindakaas 650 g',
        'offers' => ['@type' => 'Offer', 'price' => '3.49', 'priceCurrency' => 'EUR', 'availability' => 'https://schema.org/InStock'],
    ], JSON_THROW_ON_ERROR);

    return [
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        $url => Http::response(withJsonLd($json), $status, ['Content-Type' => 'text/html']),
    ];
}

function storedNameSearch(string $text, string $link = 'https://shop.example.com/p/1'): WebSearch
{
    return WebSearch::query()->create([
        'query_hash' => WebSearch::hashOf($text, 'nl'),
        'query' => WebSearch::normalise($text),
        'results' => [['title' => 'Demo Pindakaas 650 g', 'link' => $link, 'snippet' => 'Op voorraad', 'position' => 1]],
        'searched_at' => now(),
    ]);
}

function nameSearchOutboundCalls(): int
{
    return count(Http::recorded(static fn (Request $request): bool => $request->url() === SerperProvider::ENDPOINT
        || $request->url() === TypeSafeClient::ENDPOINT
        || str_contains($request->url(), 'bol.com')));
}

/**
 * What is typed in the wizard's one input, looked up.
 *
 * @return TestResponse<Response>
 */
function lookUpName(string $typed): TestResponse
{
    return test()->postJson(route('app.name-search'), ['query' => $typed]);
}

/**
 * "Search the web" under what {@see lookUpName()}, or an earlier web search, gave.
 *
 * @param  TestResponse<Response>  $before
 * @return TestResponse<Response>
 */
function searchTheWebAfter(TestResponse $before): TestResponse
{
    return test()->postJson(route('app.name-search.web'), ['ticket' => $before->json('web.ticket') ?? $before->json('ticket')]);
}

function useUpWebSearches(User $user): void
{
    for ($i = 0; $i < Entitlements::for($user)->webSearchesPerDay(); $i++) {
        RateLimiter::increment("name-search:web:{$user->id}:" . now('UTC')->toDateString(), 86_400);
    }
}

function signInToNameSearch(): User
{
    $user = User::factory()->create();
    test()->actingAs($user);

    return $user;
}

/** The ticket of a name search another account did. */
function lookUpNameAsSomeoneElse(): string
{
    signInToNameSearch();
    $ticket = lookUpName('demo pindakaas 650 g')->json('web.ticket');

    return is_string($ticket) ? $ticket : '';
}

describe('a link', function (): void {
    test('is recognised, whatever its case, spacing or trailing words, and opens its preview', function (string $typed): void {
        Http::fake(nameSearchShopPage());
        signInToNameSearch();

        $link = lookUpName($typed)->assertOk()->assertJsonMissingPath('rows')->json('link');

        expect($link)->toBeString();
        probeShop(is_string($link) ? $link : '')
            ->assertJsonPath('state', 'preview')
            ->assertJsonPath('preview.title', 'Demo Pindakaas 650 g');
        expect(nameSearchOutboundCalls())->toBe(0);
    })->with([
        'uppercase scheme' => 'HTTPS://shop.example.com/p/1',
        'whitespace around it' => "  https://shop.example.com/p/1 \n",
        'words after it' => 'https://shop.example.com/p/1 pindakaas van de aanbieding',
        'no scheme' => 'shop.example.com/p/1',
    ]);

    test('may be longer than a name', function (): void {
        $url = 'https://shop.example.com/p/' . str_repeat('a', 250);
        Http::fake(nameSearchShopPage($url));
        signInToNameSearch();

        lookUpName($url)->assertOk()->assertJsonPath('link', $url);
        probeShop($url)->assertJsonPath('state', 'preview');
    });

    test('that is malformed gets the error of the shop check, not a name search', function (): void {
        Http::fake();
        signInToNameSearch();

        $link = lookUpName('https://')->assertOk()->json('link');
        expect($link)->toBeString();
        probeShop(is_string($link) ? $link : '')->assertJsonPath('state', 'error');

        Http::assertNothingSent();
    });
});

describe('a name', function (): void {
    test('that is too short or too long gets a field error and searches nothing', function (string $typed): void {
        Http::fake();
        signInToNameSearch();

        lookUpName($typed)->assertJsonValidationErrors('query');

        Http::assertNothingSent();
    })->with([
        'nothing' => '',
        'two characters' => 'ab',
        'two characters with spaces' => '  ab  ',
        'only search operators' => 'site:ah.nl',
        'over 200 characters' => trim(str_repeat('pindakaas ', 21)),
    ]);

    test('searches the catalogue and bol.com for the text without its search operators', function (): void {
        config()->set('services.bol.api.client_id', 'client-id');
        config()->set('services.bol.api.client_secret', 'client-secret');
        CheckjebonChain::query()->create(['chain' => 'bol', 'label' => 'bol.com', 'base_url' => 'https://www.bol.com/nl/nl/p/', 'refreshed_at' => now()]);
        fakeBolApi([BolCatalogClient::BASE_URL . '/products/search*' => Http::response(['results' => [
            bolProductJson('8710400000017', 'Demo Melk halfvol 1 l', '9300000000001', 1.29),
        ]])]);
        seedRow('ah', 'AH Halfvolle melk', '1 l', '1.19');
        signInToNameSearch();

        lookUpName('melk site:ah.nl')
            ->assertOk()
            ->assertJsonPath('link', null)
            ->assertJsonPath('text', 'melk site:ah.nl')
            ->assertJsonPath('rows.0.title', 'AH Halfvolle melk')
            ->assertJsonPath('rows.0.price', '€1.19')
            ->assertJsonPath('rows.1.title', 'Demo Melk halfvol 1 l')
            ->assertJsonPath('announcement', '2 products found.');

        Http::assertSent(static fn (Request $request): bool => str_contains($request->url(), '/products/search') && $request['search-term'] === 'melk');
    });

    test('with nothing found offers the web search', function (): void {
        signInToNameSearch();

        lookUpName('Demo Pindakaas 650 g')
            ->assertJsonPath('rows', [])
            ->assertJsonPath('announcement', 'Nothing found for this name.')
            ->assertJsonPath('web.offered', true)
            ->assertJsonPath('web.block', null);
    });

    test('asks for the page photo only for a supermarket row without a known one', function (): void {
        Http::fake();
        seedRow('ah', 'Demo pindakaas', '650 g', link: 'wi1/demo-pindakaas');
        seedRow('jumbo', 'Demo pindakaas crunchy', '650 g', link: 'demo-pindakaas-crunchy-1ZK');
        Shop::factory()->create(['url' => 'https://www.jumbo.com/producten/demo-pindakaas-crunchy-1ZK', 'image_url' => 'https://static.jumbo.test/crunchy.png']);
        signInToNameSearch();

        lookUpName('demo pindakaas')
            ->assertJsonCount(2, 'rows')
            ->assertJsonPath('rows.0.title', 'Demo pindakaas')
            ->assertJsonPath('rows.0.photo', null)
            ->assertJsonPath('rows.0.fetchedPhoto', URL::signedRoute('app.name-search.photo', ['url' => 'https://www.ah.nl/producten/product/wi1/demo-pindakaas']))
            ->assertJsonPath('rows.1.title', 'Demo pindakaas crunchy')
            ->assertJsonPath('rows.1.photo', 'https://static.jumbo.test/crunchy.png')
            ->assertJsonPath('rows.1.fetchedPhoto', null);
    });

    test('over the per-minute limit says so', function (): void {
        Http::fake();
        $user = signInToNameSearch();
        seedRow('ah', 'Demo pindakaas', '650 g');

        for ($i = 0; $i < 20; $i++) {
            RateLimiter::increment("name-search:local:{$user->id}");
        }

        lookUpName('demo pindakaas')->assertJsonValidationErrors(['query' => 'Too many searches. Wait a minute and try again.']);
    });

    test('with a slash and a dot in it is searched as a name, not probed as a link', function (): void {
        Http::fake();
        signInToNameSearch();

        lookUpName('1.5/2 liter melk')->assertOk()->assertJsonPath('link', null)->assertJsonPath('text', '1.5/2 liter melk');

        Http::assertNothingSent();
    });

    test('tells that bol.com failed, with the catalogue results', function (): void {
        config()->set('services.bol.api.client_id', 'client-id');
        config()->set('services.bol.api.client_secret', 'client-secret');
        CheckjebonChain::query()->create(['chain' => 'bol', 'label' => 'bol.com', 'base_url' => 'https://www.bol.com/nl/nl/p/', 'refreshed_at' => now()]);
        fakeBolApi([BolCatalogClient::BASE_URL . '/products/search*' => Http::response(['message' => 'Too many requests'], 429)]);
        seedRow('ah', 'Demo pindakaas', '650 g');
        signInToNameSearch();

        lookUpName('demo pindakaas')
            ->assertJsonPath('bolFailed', true)
            ->assertJsonPath('rows.0.title', 'Demo pindakaas');
    });
});

describe('the web search', function (): void {
    test('takes only a ticket of this account\'s own search', function (Closure $ticket): void {
        Http::fake();
        $theirs = lookUpNameAsSomeoneElse();
        signInToNameSearch();

        $this->postJson(route('app.name-search.web'), ['ticket' => $ticket($theirs)])->assertJsonValidationErrors('ticket');

        Http::assertNothingSent();
    })->with([
        'missing' => [fn (string $theirs): string => ''],
        'made up' => [fn (string $theirs): string => 'demo pindakaas 650 g'],
        'another account\'s' => [fn (string $theirs): string => $theirs],
        'changed' => [fn (string $theirs): string => strrev($theirs)],
    ]);

    test('shows the gate hint for a vague name, without searching', function (): void {
        Http::fake();
        signInToNameSearch();

        searchTheWebAfter(lookUpName('melk'))
            ->assertOk()
            ->assertJsonPath('found', false)
            ->assertJsonPath('block', NameSearchVerdict::TooVague->hint())
            ->assertJsonPath('announcement', 'Add the brand or the size, and search again.');

        Http::assertNothingSent();
    });

    test('asks Jev once for a text, also when the search is clicked again', function (): void {
        config()->set('services.typesafe.key', 'test-key');
        $user = User::factory()->create(['shop_checks' => true]);
        subscribeUser($user);
        Http::fake([
            SerperProvider::ENDPOINT => Http::response([], 500),
            TypeSafeClient::ENDPOINT => Http::response(['answers' => [TypeSafeClient::NAME_SEARCH_QUESTION => ['probabilities' => [
                NameSearchQuestion::TOO_VAGUE => 0.1,
                NameSearchQuestion::SPECIFIC_PRODUCT => 0.9,
            ]]]]),
        ]);
        $this->actingAs($user->refresh());

        $first = searchTheWebAfter(lookUpName('demo pindakaas 650 g'))
            ->assertJsonPath('found', false)
            ->assertJsonPath('block', null)
            ->assertJsonPath('note', 'The web search failed. Try again, or paste a link.');
        searchTheWebAfter($first)->assertJsonPath('found', false);

        expect(Http::recorded(static fn (Request $request): bool => $request->url() === TypeSafeClient::ENDPOINT))->toHaveCount(1)
            ->and(Http::recorded(static fn (Request $request): bool => $request->url() === SerperProvider::ENDPOINT))->toHaveCount(2);
    });

    test('is off with the budget text once today’s searches are used', function (): void {
        Http::fake();
        useUpWebSearches(signInToNameSearch());

        $results = lookUpName('demo pindakaas 650 g')
            ->assertJsonPath('web.offered', true)
            ->assertJsonPath('web.block', 'You have used today’s web searches. Paste a link, or try again tomorrow.');

        // The button is off, and the endpoint refuses as well.
        searchTheWebAfter($results)->assertJsonPath('found', false);
        Http::assertNothingSent();
    });

    test('is off with the budget text when the cap was spent since the lookup', function (): void {
        Http::fake();
        $user = signInToNameSearch();
        $results = lookUpName('demo pindakaas 650 g')->assertJsonPath('web.block', null);
        useUpWebSearches($user);

        searchTheWebAfter($results)
            ->assertJsonPath('found', false)
            ->assertJsonPath('block', 'You have used today’s web searches. Paste a link, or try again tomorrow.');

        Http::assertNothingSent();
    });

    test('stays on at the budget for a text searched before, and lists it free', function (): void {
        Http::fake();
        $user = signInToNameSearch();
        storedNameSearch('demo pindakaas 650 g');
        useUpWebSearches($user);

        $results = lookUpName('demo pindakaas 650 g')->assertJsonPath('web.block', null);
        searchTheWebAfter($results)
            ->assertJsonPath('found', true)
            ->assertJsonPath('rows.0.url', 'https://shop.example.com/p/1')
            ->assertJsonPath('announcement', 'The web search found one result.');

        Http::assertNothingSent();
    });

    test('is not offered while web search is switched off', function (): void {
        Http::fake();
        config()->set('dipcatch.web_discovery.enabled', false);
        signInToNameSearch();

        lookUpName('demo pindakaas 650 g')->assertJsonPath('web.offered', false);

        Http::assertNothingSent();
    });

    test('still lists a text searched before while web search is switched off', function (): void {
        Http::fake();
        config()->set('dipcatch.web_discovery.enabled', false);
        signInToNameSearch();
        storedNameSearch('demo pindakaas 650 g');

        $results = lookUpName('demo pindakaas 650 g')->assertJsonPath('web.offered', true);
        searchTheWebAfter($results)->assertJsonPath('found', true)->assertJsonPath('rows.0.url', 'https://shop.example.com/p/1');

        Http::assertNothingSent();
    });

    test('is off with the budget text for a plan with no web searches a day', function (): void {
        Http::fake();
        config()->set('plans.free.web_searches_per_day', 0);
        signInToNameSearch();

        lookUpName('demo pindakaas 650 g')->assertJsonPath('web.block', 'You have used today’s web searches. Paste a link, or try again tomorrow.');

        Http::assertNothingSent();
    });

    test('judges a new text on its own, not on the verdict of the one before', function (): void {
        Http::fake();
        signInToNameSearch();
        storedNameSearch('demo pindakaas 650 g');

        expect(searchTheWebAfter(lookUpName('melk'))->json('block'))->not->toBeNull();

        searchTheWebAfter(lookUpName('demo pindakaas 650 g')->assertJsonPath('web.block', null))->assertJsonPath('found', true);
        lookUpName('demo hagelslag 400 g')->assertJsonPath('web.block', null)->assertJsonPath('rows', []);
    });
});

test('a listed link opens the preview, with the product that already tracks it', function (): void {
    Http::fake(nameSearchShopPage());
    $user = signInToNameSearch();
    storedNameSearch('demo pindakaas 650 g');
    $tracked = Product::factory()->for($user)->create(['title' => 'Pindakaas']);
    Shop::factory()->for($tracked)->create(['url' => 'https://shop.example.com/p/1', 'url_hash' => UrlNormalizer::hash('https://shop.example.com/p/1')]);

    $url = searchTheWebAfter(lookUpName('demo pindakaas 650 g'))->json('rows.0.url');

    probeShop(is_string($url) ? $url : '')
        ->assertJsonPath('state', 'preview')
        ->assertJsonPath('preview.existingProduct.title', 'Pindakaas');
});

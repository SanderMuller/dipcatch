<?php declare(strict_types=1);

use App\Enums\ScrapeStatus;
use App\Services\ShopFetcher\Exceptions\Blocked;
use App\Services\ShopFetcher\Exceptions\HttpError;
use App\Services\ShopFetcher\Exceptions\NotServable;
use App\Services\ShopFetcher\Exceptions\RateLimitedByHost;
use App\Services\ShopFetcher\Exceptions\RobotsDisallowed;
use App\Services\ShopFetcher\Exceptions\TemporaryFailure;
use App\Services\ShopFetcher\HostFetchMemory;
use App\Services\ShopFetcher\ShopFetcher;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    Cache::flush();
    // The named limiter is keyed by host; clear any leftover hits.
    RateLimiter::clear('dipcatch:fetcher:host:example.com');
    RateLimiter::clear('dipcatch:fetcher:host:blocked.com');
    RateLimiter::clear('dipcatch:fetcher:host:slow.com');
    RateLimiter::clear('dipcatch:fetcher:host:shop.test');
});

test('robots.txt 404 → fail-open, fetches the page', function (): void {
    Http::fake([
        'https://example.com/robots.txt' => Http::response('', 404),
        'https://example.com/p/1' => Http::response('<html>ok</html>', 200, ['Content-Type' => 'text/html']),
    ]);

    $result = app(ShopFetcher::class)->fetch('https://example.com/p/1');

    expect($result->html)->toContain('ok')
        ->and($result->host)->toBe('example.com')
        ->and($result->statusCode)->toBe(200);
});

test('robots.txt explicitly disallows our UA → RobotsDisallowed', function (): void {
    Http::fake([
        'https://example.com/robots.txt' => Http::response("User-agent: *\nDisallow: /p/", 200),
        'https://example.com/p/1' => Http::response('<html>nope</html>', 200),
    ]);

    expect(fn () => app(ShopFetcher::class)->fetch('https://example.com/p/1'))
        ->toThrow(RobotsDisallowed::class);
});

test('robots.txt allows different path but disallows ours', function (): void {
    Http::fake([
        'https://example.com/robots.txt' => Http::response("User-agent: *\nDisallow: /private/", 200),
        'https://example.com/p/1' => Http::response('<html>ok</html>', 200),
    ]);

    $result = app(ShopFetcher::class)->fetch('https://example.com/p/1');

    expect($result->statusCode)->toBe(200);
});

test('Cloudflare challenge body on 403 → Blocked', function (): void {
    Http::fake([
        'https://blocked.com/robots.txt' => Http::response('', 404),
        'https://blocked.com/p/1' => Http::response('<html>Just a moment...</html>', 403),
    ]);

    expect(fn () => app(ShopFetcher::class)->fetch('https://blocked.com/p/1'))
        ->toThrow(Blocked::class);
});

test('a bot-wall page is reported blocked, whatever status it comes with', function (string $body, int $status): void {
    Http::fake([
        'https://blocked.com/robots.txt' => Http::response('', 404),
        'https://blocked.com/p/1' => Http::response($body, $status),
    ]);

    expect(fn () => app(ShopFetcher::class)->fetch('https://blocked.com/p/1'))
        ->toThrow(Blocked::class);
})->with([
    'script challenge, rossmann.de' => ['<html><head><title>Client Challenge</title></head><body><noscript>JavaScript is disabled</noscript></body></html>', 200],
    'PerimeterX, walmart.com' => ['<html><head><title>Robot or human?</title></head><body></body></html>', 200],
    'PerimeterX, samsclub.com' => ["<html><head><title>Let us know you're not a robot - Sam's Club</title></head></html>", 200],
    'PerimeterX on 307, gnc.com' => ['<html><head><title>Access to this page has been denied</title></head></html>', 307],
    'Baleen, cdiscount.com' => ['<html><head><title>Cdiscount</title><script>var __blnChallengeStore={};</script></head></html>', 200],
]);

test('401 → Blocked', function (): void {
    Http::fake([
        'https://blocked.com/robots.txt' => Http::response('', 404),
        'https://blocked.com/p/1' => Http::response('nope', 401),
    ]);

    expect(fn () => app(ShopFetcher::class)->fetch('https://blocked.com/p/1'))
        ->toThrow(Blocked::class);
});

test('429 → RateLimitedByHost with Retry-After', function (): void {
    Http::fake([
        'https://example.com/robots.txt' => Http::response('', 404),
        'https://example.com/p/1' => Http::response('slow down', 429, ['Retry-After' => '120']),
    ]);

    try {
        app(ShopFetcher::class)->fetch('https://example.com/p/1');
        $this->fail('expected RateLimitedByHost');
    } catch (RateLimitedByHost $e) {
        expect($e->retryAfterSeconds)->toBe(120);
    }
});

test('5xx → TemporaryFailure', function (): void {
    Http::fake([
        'https://example.com/robots.txt' => Http::response('', 404),
        'https://example.com/p/1' => Http::response('oops', 503),
    ]);

    expect(fn () => app(ShopFetcher::class)->fetch('https://example.com/p/1'))
        ->toThrow(TemporaryFailure::class);
});

test('404 → HttpError', function (): void {
    Http::fake([
        'https://example.com/robots.txt' => Http::response('', 404),
        'https://example.com/p/1' => Http::response('not found', 404),
    ]);

    expect(fn () => app(ShopFetcher::class)->fetch('https://example.com/p/1'))
        ->toThrow(HttpError::class);
});

test('per-host rate limit kicks in after N requests in a minute', function (): void {
    config()->set('dipcatch.fetcher.rate_limit_per_minute', 2);

    Http::fake([
        'https://example.com/robots.txt' => Http::response('', 404),
        'https://example.com/p/1' => Http::response('<html>ok</html>', 200),
    ]);

    app(ShopFetcher::class)->fetch('https://example.com/p/1');
    app(ShopFetcher::class)->fetch('https://example.com/p/1');

    expect(fn () => app(ShopFetcher::class)->fetch('https://example.com/p/1'))
        ->toThrow(RateLimitedByHost::class);
});

test('host normalization strips www.', function (): void {
    Http::fake([
        'https://example.com/robots.txt' => Http::response('', 404),
        'https://www.example.com/p/1' => Http::response('<html>ok</html>', 200),
    ]);

    $result = app(ShopFetcher::class)->fetch('https://www.example.com/p/1');

    expect($result->host)->toBe('example.com');
});

test('response larger than body_cap_bytes throws HttpError(413)', function (): void {
    config()->set('dipcatch.fetcher.body_cap_bytes', 1024);
    $bigBody = '<html>' . str_repeat('x', 4096) . '</html>';
    Http::fake([
        'https://example.com/robots.txt' => Http::response('', 404),
        'https://example.com/p/1' => Http::response($bigBody, 200, ['Content-Type' => 'text/html']),
    ]);

    try {
        app(ShopFetcher::class)->fetch('https://example.com/p/1');
        $this->fail('Expected HttpError(413), got nothing.');
    } catch (HttpError $e) {
        expect($e->statusCode)->toBe(413);
    }
});

test('an Imperva challenge served as 200 is a block, not a page to parse', function (): void {
    $challenge = '<html style="height:100%"><head><script src="/_Incapsula_Resource?SWJIYLWA=719d"></script></head>'
        . '<body><iframe src="/_Incapsula_Resource?SWUDNSAI=31">Request unsuccessful. Incapsula incident ID: '
        . '1487000310066016754-28872320744359880</iframe></body></html>';

    Http::fake([
        'https://shop.test/robots.txt' => Http::response('', 404),
        'https://shop.test/p/1' => Http::response($challenge, 200, ['Content-Type' => 'text/html']),
    ]);

    expect(fn (): mixed => app(ShopFetcher::class)->fetch('https://shop.test/p/1'))
        ->toThrow(Blocked::class);
});

test('a host that never serves its prices is refused after the fetch', function (): void {
    Http::fake([
        'https://www.plus.nl/robots.txt' => Http::response('', 404),
        'https://www.plus.nl/product/fanta-1500-ml-991700' => Http::response('<html>app shell</html>', 200),
    ]);

    expect(fn (): mixed => app(ShopFetcher::class)->fetch('https://www.plus.nl/product/fanta-1500-ml-991700'))
        ->toThrow(NotServable::class);
});

test('the refusal reports as needs_js, the same dead end as a JS-rendered page', function (): void {
    $exception = new NotServable('plus.nl', 'plus_spa');

    expect($exception->status())->toBe(ScrapeStatus::NeedsJs)
        ->and($exception->reason)->toBe('plus_spa');
});

test('a redirect onto a host that never serves its prices is refused', function (): void {
    RateLimiter::clear(ShopFetcher::throttleKey('coop.nl'));

    Http::fake([
        'https://www.coop.nl/robots.txt' => Http::response('', 404),
        'https://www.coop.nl/product/wp01234/melk' => Http::response('', 301, ['Location' => 'https://www.plus.nl']),
        'https://www.plus.nl' => Http::response('<html>plus</html>', 200),
    ]);

    expect(fn (): mixed => app(ShopFetcher::class)->fetch('https://www.coop.nl/product/wp01234/melk'))
        ->toThrow(NotServable::class);
});

test('a redirect to a page above the product reports the product gone', function (string $target): void {
    RateLimiter::clear(ShopFetcher::throttleKey('shop.test'));

    Http::fake([
        'https://shop.test/robots.txt' => Http::response('', 404),
        'https://shop.test/shop/dogs/josera/2200616' => Http::response('', 308, ['Location' => $target]),
        $target => Http::response('<html>a list of other products</html>', 200),
    ]);

    expect(fn (): mixed => app(ShopFetcher::class)->fetch('https://shop.test/shop/dogs/josera/2200616'))
        ->toThrow(HttpError::class, 'a page above the one asked for');
})->with([
    'its category' => ['https://shop.test/shop/dogs/josera'],
    'the home page' => ['https://shop.test/'],
]);

test('a redirect to the category above a slug that ends in its number reports the product gone', function (): void {
    // petsmart.ca, 2026-10-06: the product number ends the slug.
    RateLimiter::clear(ShopFetcher::throttleKey('shop.test'));

    Http::fake([
        'https://shop.test/robots.txt' => Http::response('', 404),
        'https://shop.test/dog/food/dry-food/canidae-salmon-and-oats-57815.html' => Http::response('', 307, ['Location' => 'https://shop.test/dog/food/dry-food']),
        'https://shop.test/dog/food/dry-food' => Http::response('<html>a list of other products</html>', 200),
    ]);

    expect(fn (): mixed => app(ShopFetcher::class)->fetch('https://shop.test/dog/food/dry-food/canidae-salmon-and-oats-57815.html'))
        ->toThrow(HttpError::class, 'a page above the one asked for');
});

test('a redirect that drops a product name without a number reports the product gone', function (): void {
    // houseofparfum.nl, 2026-12-30: a removed product answers 302 to the shop page.
    RateLimiter::clear(ShopFetcher::throttleKey('shop.test'));

    Http::fake([
        'https://shop.test/robots.txt' => Http::response('', 404),
        'https://shop.test/shop/dr-organic-virgin-coconut-oil-deodorant-roll-on-50ml' => Http::response('', 302, ['Location' => 'https://shop.test/shop/']),
        'https://shop.test/shop/' => Http::response('<html>a list of other products</html>', 200),
    ]);

    expect(fn (): mixed => app(ShopFetcher::class)->fetch('https://shop.test/shop/dr-organic-virgin-coconut-oil-deodorant-roll-on-50ml'))
        ->toThrow(HttpError::class, 'a page above the one asked for');
});

test('a Decathlon product that redirects out of its product pages is reported gone', function (string $host): void {
    // decathlon.nl, 2026-11-21: a dropped product answers 307 to a category
    // in another branch, whose JSON-LD prices the whole range from €2.69.
    RateLimiter::clear(ShopFetcher::throttleKey($host));
    $requested = "https://www.{$host}/p/eiwitten-gold-whey-standard-100-isolate-chocolade-930-g/_/R-p-X8794424";
    $category = "https://www.{$host}/sporten/crosstraining/whey-proteine";

    Http::fake([
        "https://www.{$host}/robots.txt" => Http::response('', 404),
        $requested => Http::response('', 307, ['Location' => $category]),
        $category => Http::response('<html>a list of other products</html>', 200),
    ]);

    expect(fn (): mixed => app(ShopFetcher::class)->fetch($requested))
        ->toThrow(HttpError::class, 'left the product pages');
})->with(['decathlon.nl', 'decathlon.co.uk']);

test('a Decathlon redirect that stays on a product page still reads the product', function (string $requested, string $target): void {
    // decathlon.nl, 2026-11-21: an old address, a wrong slug and an unknown
    // variant each answer 308 to the product's own page.
    RateLimiter::clear(ShopFetcher::throttleKey('decathlon.nl'));

    Http::fake([
        'https://www.decathlon.nl/robots.txt' => Http::response('', 404),
        $requested => Http::response('', 308, ['Location' => $target]),
        $target => Http::response('<html>ok</html>', 200),
    ]);

    expect(app(ShopFetcher::class)->fetch($requested)->finalUrl)->toBe($target);
})->with([
    'the old address' => ['https://www.decathlon.nl/p/whey-aardbei-780-gram/_/R-p-387343', 'https://www.decathlon.nl/p/whey-aardbei-780-gram/387343/g42m9034074'],
    'a wrong slug' => ['https://www.decathlon.nl/p/wrong-slug/387343/g42m9034074', 'https://www.decathlon.nl/p/whey-aardbei-780-gram/387343/g42m9034074'],
    'a language prefix' => ['https://www.decathlon.be/nl/p/whey/_/R-p-387343', 'https://www.decathlon.be/nl/p/whey/387343/g42m9034074'],
]);

test('another shop may move a product out of a p segment', function (): void {
    RateLimiter::clear(ShopFetcher::throttleKey('shop.test'));

    Http::fake([
        'https://shop.test/robots.txt' => Http::response('', 404),
        'https://shop.test/p/coffee-123' => Http::response('', 301, ['Location' => 'https://shop.test/coffee/beans-123']),
        'https://shop.test/coffee/beans-123' => Http::response('<html>ok</html>', 200),
    ]);

    expect(app(ShopFetcher::class)->fetch('https://shop.test/p/coffee-123')->finalUrl)->toBe('https://shop.test/coffee/beans-123');
});

test('a redirect that drops a size or a numbered slug below the product number still reads the product', function (string $requested, string $target): void {
    RateLimiter::clear(ShopFetcher::throttleKey('shop.test'));

    Http::fake([
        'https://shop.test/robots.txt' => Http::response('', 404),
        $requested => Http::response('', 301, ['Location' => $target]),
        $target => Http::response('<html>ok</html>', 200),
    ]);

    expect(app(ShopFetcher::class)->fetch($requested)->finalUrl)->toBe($target);
})->with([
    'a size' => ['https://shop.test/product/kibble/5', 'https://shop.test/product/kibble'],
    'a numbered slug' => ['https://shop.test/p/123/coffee-500', 'https://shop.test/p/123'],
    'a long name below a code' => ['https://shop.test/p/B00552K0GM/whole-coffee-beans-dark-roast', 'https://shop.test/p/B00552K0GM'],
    'a long name below another name' => ['https://shop.test/whole-coffee-beans/questions-and-answers', 'https://shop.test/whole-coffee-beans'],
    'a tab below a short name' => ['https://shop.test/product/kibble/customer-reviews', 'https://shop.test/product/kibble'],
    'a size below a numbered slug' => ['https://shop.test/p/kibble-12345/1000', 'https://shop.test/p/kibble-12345'],
]);

test('an Amazon link that carries a ref and a session id still reads the product it redirects to', function (string $requested, string $target): void {
    // amazon.nl, 2026-12-15: a link from a product list answers 301 to the
    // product's own page, dropping `/ref=…` and the session id `257-0855239-6505501`.
    RateLimiter::clear(ShopFetcher::throttleKey('amazon.nl'));

    Http::fake([
        'https://www.amazon.nl/robots.txt' => Http::response('', 404),
        $requested => Http::response('', 301, ['Location' => $target]),
        $target => Http::response('<html>ok</html>', 200),
    ]);

    expect(app(ShopFetcher::class)->fetch($requested)->finalUrl)->toBe($target);
})->with([
    'a slug, a ref and a session id' => ['https://www.amazon.nl/Logitech-USB-mini-ontvanger/dp/B00552K0GM/ref=pd_sbs_d_sccl_1_4/257-0855239-6505501?th=1', 'https://www.amazon.nl/Logitech-USB-mini-ontvanger/dp/B00552K0GM'],
    'gp/product, a ref and a session id' => ['https://www.amazon.nl/gp/product/B00552K0GM/ref=ppx_yo_dt_b_asin_title_o00/262-1234567-7654321', 'https://www.amazon.nl/gp/product/B00552K0GM'],
    'a ref only' => ['https://www.amazon.nl/dp/B00552K0GM/ref=sr_1_1', 'https://www.amazon.nl/dp/B00552K0GM'],
]);

test('an Amazon product that redirects to the home page is still reported gone', function (): void {
    RateLimiter::clear(ShopFetcher::throttleKey('amazon.nl'));

    Http::fake([
        'https://www.amazon.nl/robots.txt' => Http::response('', 404),
        'https://www.amazon.nl/dp/B00552K0GM/ref=sr_1_1/257-0855239-6505501' => Http::response('', 301, ['Location' => 'https://www.amazon.nl/']),
        'https://www.amazon.nl/' => Http::response('<html>a list of other products</html>', 200),
    ]);

    expect(fn (): mixed => app(ShopFetcher::class)->fetch('https://www.amazon.nl/dp/B00552K0GM/ref=sr_1_1/257-0855239-6505501'))
        ->toThrow(HttpError::class, 'a page above the one asked for');
});

test('a redirect that drops only a slug still reads the product', function (): void {
    RateLimiter::clear(ShopFetcher::throttleKey('shop.test'));

    Http::fake([
        'https://shop.test/robots.txt' => Http::response('', 404),
        'https://shop.test/p/123/coffee-beans' => Http::response('', 301, ['Location' => 'https://shop.test/p/123']),
        'https://shop.test/p/123' => Http::response('<html>ok</html>', 200),
    ]);

    expect(app(ShopFetcher::class)->fetch('https://shop.test/p/123/coffee-beans')->finalUrl)->toBe('https://shop.test/p/123');
});

test('a redirect target is checked against its own robots.txt', function (): void {
    RateLimiter::clear(ShopFetcher::throttleKey('shop.test'));

    Http::fake([
        'https://shop.test/robots.txt' => Http::response('', 404),
        'https://shop.test/p/1' => Http::response('', 301, ['Location' => 'https://other.test/p/1']),
        'https://other.test/robots.txt' => Http::response("User-agent: *\nDisallow: /p/", 200),
        'https://other.test/p/1' => Http::response('<html>should never be read</html>', 200),
    ]);

    expect(fn (): mixed => app(ShopFetcher::class)->fetch('https://shop.test/p/1'))
        ->toThrow(RobotsDisallowed::class);

    // The refusal happens before the disallowed page is requested.
    Http::assertNotSent(static fn ($request): bool => $request->url() === 'https://other.test/p/1');
});

test('a redirect target its own robots.txt allows is followed', function (): void {
    RateLimiter::clear(ShopFetcher::throttleKey('shop.test'));

    Http::fake([
        'https://shop.test/robots.txt' => Http::response('', 404),
        'https://shop.test/p/1' => Http::response('', 301, ['Location' => 'https://other.test/p/1']),
        'https://other.test/robots.txt' => Http::response("User-agent: *\nDisallow: /admin/", 200),
        'https://other.test/p/1' => Http::response('<html>ok</html>', 200, ['Content-Type' => 'text/html']),
    ]);

    $result = app(ShopFetcher::class)->fetch('https://shop.test/p/1');

    expect($result->host)->toBe('other.test')
        ->and($result->html)->toContain('ok');
});

test('a host that keeps blocking is remembered as persistent', function (): void {
    Http::fake([
        'https://blocked.com/robots.txt' => Http::response('', 404),
        'https://blocked.com/p/*' => Http::response('nope', 403),
    ]);

    $memory = app(HostFetchMemory::class);

    foreach (range(1, HostFetchMemory::PERSISTENT_AFTER) as $i) {
        RateLimiter::clear('dipcatch:fetcher:host:blocked.com');

        try {
            app(ShopFetcher::class)->fetch("https://blocked.com/p/{$i}");
        } catch (Blocked) {
            // Counted below.
        }
    }

    expect($memory->count('blocked.com', HostFetchMemory::KIND_BLOCKED))->toBe(HostFetchMemory::PERSISTENT_AFTER)
        ->and($memory->isPersistent('blocked.com', HostFetchMemory::KIND_BLOCKED))->toBeTrue()
        ->and($memory->isPersistent('blocked.com', HostFetchMemory::KIND_SILENT))->toBeFalse();
});

test('a host that answers again is no longer described as failing', function (): void {
    Http::fake([
        'https://example.com/robots.txt' => Http::response('', 404),
        'https://example.com/p/1' => Http::response('boom', 503),
        'https://example.com/p/2' => Http::response('<html>ok</html>', 200, ['Content-Type' => 'text/html']),
    ]);

    $memory = app(HostFetchMemory::class);

    try {
        app(ShopFetcher::class)->fetch('https://example.com/p/1');
    } catch (TemporaryFailure) {
        // Counted below.
    }

    expect($memory->count('example.com', HostFetchMemory::KIND_SILENT))->toBe(1);

    RateLimiter::clear('dipcatch:fetcher:host:example.com');

    app(ShopFetcher::class)->fetch('https://example.com/p/2');

    expect($memory->count('example.com', HostFetchMemory::KIND_SILENT))->toBe(0);
});

test('the failure count survives a cleared cache, because it does not live there', function (): void {
    Http::fake([
        'https://blocked.com/robots.txt' => Http::response('', 404),
        'https://blocked.com/p/*' => Http::response('nope', 403),
    ]);

    $memory = app(HostFetchMemory::class);

    foreach (range(1, HostFetchMemory::PERSISTENT_AFTER) as $i) {
        RateLimiter::clear('dipcatch:fetcher:host:blocked.com');

        // Whatever the environment's cache store is, or does between
        // requests, must not decide whether a shop looks persistently
        // blocked. In production it read zero every time.
        Cache::flush();

        try {
            app(ShopFetcher::class)->fetch("https://blocked.com/p/{$i}");
        } catch (Blocked) {
            // Counted below.
        }
    }

    expect($memory->isPersistent('blocked.com', HostFetchMemory::KIND_BLOCKED))->toBeTrue();
});

test('a 429 without a Retry-After states no interval', function (): void {
    // dierapotheker.nl sends nginx's bare 429. DipCatch used to invent sixty
    // seconds here and report it as the shop's own figure, and a caller
    // followed it four times and was refused each time.
    Http::fake([
        'https://example.com/robots.txt' => Http::response('', 404),
        'https://example.com/p/1' => Http::response('<html><head><title>429 Too Many Requests</title></head></html>', 429),
    ]);

    try {
        app(ShopFetcher::class)->fetch('https://example.com/p/1');
        $this->fail('expected RateLimitedByHost');
    } catch (RateLimitedByHost $e) {
        expect($e->retryAfterSeconds)->toBe(0);
    }
});

test('the page request sends the configured user agent', function (): void {
    Http::fake([
        'https://example.com/robots.txt' => Http::response('', 404),
        'https://example.com/p/1' => Http::response('<html>ok</html>', 200, ['Content-Type' => 'text/html']),
    ]);

    app(ShopFetcher::class)->fetch('https://example.com/p/1');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://example.com/p/1'
        && $request->hasHeader('User-Agent', Config::string('dipcatch.fetcher.user_agent')));
});

test('a missing user agent fails loudly rather than falling back to another', function (): void {
    config()->set('dipcatch.fetcher.user_agent');

    Http::fake();

    expect(fn () => app(ShopFetcher::class)->fetch('https://example.com/p/1'))
        ->toThrow(InvalidArgumentException::class);
});

test('a robots.txt that redirects inside the network is not followed', function (): void {
    config()->set('dipcatch.fetcher.allow_private_ips', false);
    Cache::put('dipcatch:dns:example.com', ['93.184.216.34'], 300);

    Http::fake([
        'https://example.com/robots.txt' => Http::response('', 302, ['Location' => 'http://127.0.0.1:8080/admin/delete-everything']),
        'http://127.0.0.1:8080/*' => Http::response("User-agent: *\nDisallow: /"),
        'https://example.com/p/1' => Http::response('<html>ok</html>', 200, ['Content-Type' => 'text/html']),
    ]);

    app(ShopFetcher::class)->fetch('https://example.com/p/1');

    Http::assertNotSent(fn (Request $request): bool => str_starts_with($request->url(), 'http://127.0.0.1'));
});

test('a robots.txt host that resolves inside the network is never fetched', function (): void {
    config()->set('dipcatch.fetcher.allow_private_ips', false);
    // The page host resolves publicly, the www-less robots host does not:
    // the robots fetch used to go out without a check.
    Cache::put('dipcatch:dns:www.example.com', ['93.184.216.34'], 300);
    Cache::put('dipcatch:dns:example.com', ['10.0.0.8'], 300);

    Http::fake([
        'https://example.com/robots.txt' => Http::response("User-agent: *\nAllow: /"),
        'https://www.example.com/p/1' => Http::response('<html>ok</html>', 200, ['Content-Type' => 'text/html']),
    ]);

    app(ShopFetcher::class)->fetch('https://www.example.com/p/1');

    Http::assertNotSent(fn (Request $request): bool => $request->url() === 'https://example.com/robots.txt');
});

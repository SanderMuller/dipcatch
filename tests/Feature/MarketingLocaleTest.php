<?php declare(strict_types=1);

use App\Http\Middleware\MarketingLocale;
use App\Models\User;
use App\Support\MarketingUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;

test('the bare marketing URL renders English whatever Accept-Language says', function (): void {
    $withoutHeader = $this->get(route('home'))->assertOk();
    $dutchHeader = $this->withHeaders(['Accept-Language' => 'nl-NL,nl;q=0.9'])->get(route('home'))->assertOk();
    $germanHeader = $this->withHeaders(['Accept-Language' => 'de-DE,de;q=0.9'])->get(route('home'))->assertOk();

    foreach ([$withoutHeader, $dutchHeader, $germanHeader] as $response) {
        $response->assertSeeHtml('<html lang="en"')->assertDontSeeHtml('<html lang="nl"')->assertSee('Same product, every shop, one alert.')->assertSeeHtml('<link rel="canonical" href="' . route('home') . '">')->assertSeeHtml('<meta property="og:locale" content="en_US">')->assertDontSeeHtml('Zelfde product');
    }
});

test('the bare privacy URL renders English whatever Accept-Language says', function (): void {
    $this->withHeaders(['Accept-Language' => 'nl-NL,nl;q=0.9'])
        ->get(route('privacy'))->assertOk()->assertSeeHtml('<html lang="en"')
        ->assertSee('What we store');
});

test('the Dutch pages render Dutch whatever Accept-Language says', function (): void {
    $this->get(route('nl.home'))->assertOk()->assertSeeHtml('<html lang="nl"')->assertSeeHtml('Zelfde product, elke winkel, één melding.');

    $this->withHeaders(['Accept-Language' => 'en-GB,en;q=0.9'])->get(route('nl.privacy'))->assertOk()->assertSeeHtml('<html lang="nl"')
        ->assertSee('Wat we opslaan');
});

test('a malformed ?lang value renders English and never reaches the page', function (string $value, array $forbidden): void {
    $response = $this->get('/?lang=' . urlencode($value))->assertOk();

    $response->assertSeeHtml('<html lang="en"')
        ->assertSee('Same product, every shop, one alert.');

    $content = (string) $response->getContent();

    foreach ($forbidden as $needle) {
        expect($content)->not->toContain($needle);
    }
})->with([
    'unsupported language' => ['fr', ['lang=fr', 'lang="fr"', 'hreflang="fr"']],
    'script injection' => [
        '<script>alert(1)</script>',
        ['alert(1)', 'alert%281%29', '%3Cscript%3E', 'lang=<script>'],
    ],
]);

test('the Accept-Language header cannot override a malformed ?lang value', function (): void {
    $this->withHeaders(['Accept-Language' => 'nl-NL,nl;q=0.9'])
        ->get('/?lang=fr')->assertOk()->assertSeeHtml('<html lang="en"');
});

test('canonical, hreflang and og:locale describe two reciprocal representations', function (string $page, string $locale, string $ogLocale): void {
    $bare = route($page);
    $dutch = route('nl.' . $page);
    $canonical = $locale === 'nl' ? $dutch : $bare;

    $response = $this->get($canonical . '?utm_source=newsletter')->assertOk();

    $response->assertSeeHtml('<link rel="canonical" href="' . $canonical . '">')->assertSeeHtml('<link rel="alternate" hreflang="en" href="' . $bare . '">')->assertSeeHtml('<link rel="alternate" hreflang="nl" href="' . $dutch . '">')->assertSeeHtml('<link rel="alternate" hreflang="x-default" href="' . $bare . '">')->assertSeeHtml('<meta property="og:locale" content="' . $ogLocale . '">');
})->with([
    'homepage, English' => ['home', 'en', 'en_US'],
    'homepage, Dutch' => ['home', 'nl', 'nl_NL'],
    'privacy, English' => ['privacy', 'en', 'en_US'],
    'privacy, Dutch' => ['privacy', 'nl', 'nl_NL'],
]);

test('both marketing pages carry a language toggle linking to their own two representations', function (): void {
    $this->get(route('home'))->assertOk()->assertSeeHtml('href="' . route('nl.home') . '" hreflang="nl"')->assertSeeHtml('href="' . route('home') . '" hreflang="en"');

    $this->get(route('privacy'))->assertOk()->assertSeeHtml('href="' . route('nl.privacy') . '" hreflang="nl"')->assertSeeHtml('href="' . route('privacy') . '" hreflang="en"');

    // A use-case page carries a slug, so the toggle has to rebuild the URL from
    // the route's parameters rather than its name alone.
    $this->get('/price-alerts/coffee')->assertOk()->assertSeeHtml('href="' . MarketingUrl::to('use-case', ['slug' => 'coffee'], 'nl') . '" hreflang="nl"');
});

test('the language toggle leaks no route defaults into its URLs', function (string $url): void {
    // `Route::view()` registers `view` and `status` as route defaults, and
    // Route::parameters() hands them back with the real ones. Interpolating
    // those produced `?view=welcome&status=200` on every page.
    $content = (string) $this->get($url)->assertOk()->getContent();

    expect($content)->not->toContain('view=welcome')
        ->and($content)->not->toContain('status=200');
})->with(['homepage' => '/', 'pricing' => '/pricing', 'privacy' => '/privacy', 'use case' => '/price-alerts/coffee', 'Dutch homepage' => '/nl', 'Dutch use case' => '/nl/prijsalert/koffie']);

test('links between the Dutch pages stay Dutch', function (): void {
    $this->get(route('nl.home'))->assertOk()->assertSeeHtml('href="' . route('nl.privacy') . '"');

    $this->get(route('nl.privacy'))->assertOk()->assertSeeHtml('href="' . route('nl.home') . '"');
});

test('the English pages link to each other', function (): void {
    $this->get(route('home'))->assertOk()->assertSeeHtml('href="' . route('privacy') . '"');

    $this->get('/?lang=fr')->assertOk()->assertSeeHtml('href="' . route('privacy') . '"');
});

test('the marketing routes stay out of shared caches', function (string $path): void {
    $response = $this->get($path)->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-cache')
        ->toContain('private');
})->with([
    'homepage' => ['/'],
    'privacy' => ['/privacy'],
    'Dutch homepage' => ['/nl'],
    'Dutch privacy' => ['/nl/privacy'],
]);

test('a Dutch marketing request does not leak its locale into the next request', function (): void {
    // Octane keeps the container between requests, so the middleware must put
    // the locale back. Both requests run in this one process.
    $this->get(route('nl.home'))->assertOk()->assertSeeHtml('<html lang="nl"');

    expect(App::getLocale())->toBe('en');

    $this->actingAs(User::factory()->create());

    $this->get('/app')->assertSuccessful();

    expect(App::getLocale())->toBe('en');
});

test('the middleware restores the locale when the request throws', function (): void {
    App::setLocale('en');

    $middleware = new MarketingLocale();
    $request = Request::create('/nl');

    $seen = [];

    $throwing = function () use (&$seen): never {
        $seen[] = App::getLocale();

        throw new RuntimeException('boom');
    };

    expect(function () use ($middleware, $request, $throwing): void {
        $middleware->handle($request, $throwing, 'nl');
    })->toThrow(RuntimeException::class, 'boom')
        ->and($seen)->toBe(['nl'])
        ->and(App::getLocale())->toBe('en');
});

test('the middleware only accepts a published locale', function (): void {
    expect(MarketingLocale::requested(Request::create('/?lang=nl')))->toBe('nl')
        ->and(MarketingLocale::requested(Request::create('/?lang=en')))->toBe('en')
        ->and(MarketingLocale::requested(Request::create('/?lang=fr')))->toBeNull()
        ->and(MarketingLocale::requested(Request::create('/')))->toBeNull()
        ->and(MarketingLocale::requested(Request::create('/?lang[]=nl')))->toBeNull();
});

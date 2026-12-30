<?php declare(strict_types=1);

use App\Support\MarketingPages;
use App\Support\MarketingUrl;
use App\Support\UseCases;
use Illuminate\Support\Facades\Route;

/**
 * Every link on the page to one of the marketing pages, as a path.
 *
 * @return list<string>
 */
function marketingPathsOn(string $html): array
{
    preg_match_all('/<a\b[^>]*?href="([^"]*)"(?![^>]*hreflang)/s', $html, $matches);

    $known = array_map(static fn (array $entry): string => $entry['loc'], MarketingPages::all());

    return array_values(array_unique(array_intersect($matches[1], $known)));
}

it('gives every marketing page a Dutch address', function (string $page, ?string $slug, string $path): void {
    $params = $slug === null ? [] : ['slug' => $slug];

    expect(MarketingUrl::to($page, $params, 'nl'))->toBe(url($path));

    $this->get($path)->assertOk()->assertSeeHtml('<html lang="nl"')->assertSeeHtml('<link rel="canonical" href="' . url($path) . '">');
})->with([
    ['home', null, '/nl'],
    ['pricing', null, '/nl/prijzen'],
    ['privacy', null, '/nl/privacy'],
    ['terms', null, '/nl/voorwaarden'],
    ['support', null, '/nl/support'],
    ['shops', null, '/nl/winkels'],
    ['price-alert-apps', null, '/nl/prijsalert-apps'],
    ['shop', 'ah-nl', '/nl/winkels/ah-nl'],
    ['use-case', 'groceries', '/nl/prijsalert/boodschappen'],
    ['use-case', 'pet-food', '/nl/prijsalert/dierenvoer'],
    ['use-case', 'coffee', '/nl/prijsalert/koffie'],
    ['use-case', 'filters', '/nl/prijsalert/filters'],
    ['use-case', 'ask-your-assistant', '/nl/prijsalert/chatgpt-en-claude'],
    ['use-case', 'beauty', '/nl/prijsalert/huidverzorging'],
    ['use-case', 'electronics', '/nl/prijsalert/elektronica'],
    ['use-case', 'toys', '/nl/prijsalert/speelgoed'],
    ['use-case', 'diy', '/nl/prijsalert/gereedschap'],
]);

it('has a Dutch route for every page in the sitemap', function (): void {
    foreach (array_unique(array_column(MarketingPages::routes(), 0)) as $page) {
        expect(Route::has('nl.' . $page))->toBeTrue("Add a Dutch route for {$page}.");
    }
});

it('gives every page a description that fits in a search result', function (): void {
    $lengths = [];

    foreach (array_column(MarketingPages::all(), 'loc') as $url) {
        $html = (string) $this->get($url)->assertOk()->getContent();
        preg_match('/<meta name="description" content="([^"]*)">/', $html, $matches);
        $lengths[$url] = mb_strlen(html_entity_decode($matches[1] ?? '', ENT_QUOTES | ENT_HTML5));
    }

    // Search engines cut a longer one off, and replace a shorter one with text of their own.
    expect(array_filter($lengths, static fn (int $length): bool => $length < 25 || $length > 160))->toBeEmpty()
        ->and($lengths)->toHaveKeys([route('home'), route('nl.home')]);
});

it('spells every category slug back to the one it came from', function (): void {
    $dutch = array_map(static fn (string $slug): string => UseCases::localSlug($slug, 'nl'), UseCases::slugs());

    expect(array_map(UseCases::fromLocalSlug(...), $dutch))->toBe(UseCases::slugs())
        ->and(array_unique($dutch))->toHaveSameSize($dutch);
});

it('does not serve an English category slug on the Dutch path', function (): void {
    $this->get('/nl/prijsalert/coffee')->assertNotFound();
    $this->get('/price-alerts/koffie')->assertNotFound();
    $this->get('/nl/winkels/nonsense')->assertNotFound();
});

it('moves an old lang link to the page it meant, in one step', function (string $old, string $new): void {
    $this->get($old)->assertStatus(301)->assertRedirect($new);
    $this->get($new)->assertOk();
})->with([
    ['/?lang=nl', '/nl'],
    ['/?lang=en', '/'],
    ['/pricing?lang=nl', '/nl/prijzen'],
    ['/privacy?lang=nl', '/nl/privacy'],
    ['/privacy?lang=en', '/privacy'],
    ['/terms-of-service?lang=nl', '/nl/voorwaarden'],
    ['/support?lang=nl', '/nl/support'],
    ['/shops?lang=nl', '/nl/winkels'],
    ['/shops/ah-nl?lang=nl', '/nl/winkels/ah-nl'],
    ['/price-alerts/groceries?lang=nl', '/nl/prijsalert/boodschappen'],
    ['/privacy-policy?lang=nl', '/nl/privacy'],
    ['/shops/etos-nl?lang=nl', '/nl/winkels'],
    'English link on a Dutch page' => ['/nl/prijsalert/koffie?lang=en', '/price-alerts/coffee'],
    'Dutch link on a Dutch page' => ['/nl/prijzen?lang=nl', '/nl/prijzen'],
]);

it('keeps the rest of the query on an old lang link', function (): void {
    $this->get('/price-alerts/coffee?utm_source=newsletter&lang=nl&utm_medium=email')
        ->assertRedirect('/nl/prijsalert/koffie?utm_source=newsletter&utm_medium=email');
});

it('cannot be sent to another page or host by the query of an old link', function (): void {
    $this->get('/shops/ah-nl?lang=nl&slug=jumbo-com')->assertRedirect('/nl/winkels/ah-nl?slug=jumbo-com');
    $this->get('/shops/poiesz-nl?lang=nl&slug=jumbo-com')->assertRedirect('/nl/winkels/poiesz-supermarkten-nl?slug=jumbo-com');
});

it('links from a page only to pages in its own language', function (string $path, bool $dutch): void {
    $paths = marketingPathsOn((string) $this->get($path)->assertOk()->getContent());

    expect($paths)->not->toBeEmpty();

    foreach ($paths as $link) {
        expect(str_starts_with($link, url('/nl')))->toBe($dutch, "{$path} links to {$link}.");
    }
})->with([
    ['/', false],
    ['/pricing', false],
    ['/shops/ah-nl', false],
    ['/price-alerts/coffee', false],
    ['/nl', true],
    ['/nl/prijzen', true],
    ['/nl/winkels', true],
    ['/nl/winkels/ah-nl', true],
    ['/nl/prijsalert/koffie', true],
    ['/nl/support', true],
    ['/nl/voorwaarden', true],
    ['/nl/privacy', true],
    ['/price-alert-apps', false],
    ['/nl/prijsalert-apps', true],
]);

it('marks the current menu item on a Dutch page', function (string $path): void {
    $this->get($path)->assertOk()->assertSeeHtmlInOrder(['href="' . url($path) . '"', 'aria-current="page"']);
})->with(['/nl/prijzen', '/nl/winkels', '/nl/support']);

it('names the page in the breadcrumb by its own language', function (): void {
    $this->get('/nl/winkels/ah-nl')->assertOk()
        ->assertSeeHtml('"item":"' . url('/nl') . '"')
        ->assertSeeHtml('"item":"' . url('/nl/winkels') . '"');
});

it('uses one Dutch word for a price alert', function (): void {
    $translations = (string) file_get_contents(lang_path('nl.json'));

    expect($translations)->not->toMatch('/prijsmelding|prijsalarm/i');
});

it('names the MCP server on the assistant page and in llms.txt', function (): void {
    $this->get('/price-alerts/ask-your-assistant')->assertOk()->assertSee('Does DipCatch have an MCP server?')->assertSee(url('/mcp'));
    $this->get('/nl/prijsalert/chatgpt-en-claude')->assertOk()->assertSee('Heeft DipCatch een MCP-server?')->assertSee(url('/mcp'));
    $this->get('/llms.txt')->assertOk()->assertSee(url('/mcp'))->assertSee(route('nl.home'));
});

<?php declare(strict_types=1);

use Illuminate\Support\Str;

/**
 * Google Play does not allow the Android app to lead somebody to prices or a
 * payment outside Google Play, so what it opens may not link there.
 *
 * @return list<string>
 */
function linksOn(string $html): array
{
    preg_match_all('/<a\s[^>]*href="([^"]*)"/', $html, $matches);

    return $matches[1];
}

it('shows a page for the app without a link to prices, the homepage or an account', function (string $route, string $lang): void {
    config()->set('site.contact_email', 'help@example.test');

    $html = (string) $this->get(route($route, ['view' => 'app', 'lang' => $lang]))->assertOk()->getContent();

    foreach (linksOn($html) as $link) {
        expect(Str::startsWith($link, ['#', 'mailto:help@example.test', 'https://autoriteitpersoonsgegevens.nl']))
            ->toBeTrue("{$link} may not be on the {$route} page in the app.");
    }

    expect($html)->toContain('mailto:help@example.test');
})->with(['privacy', 'terms'])->with(['en', 'nl']);

it('keeps the menu and the links for everybody else', function (string $route): void {
    foreach ([route($route), route($route, ['view' => 'other'])] as $url) {
        expect(linksOn((string) $this->get($url)->assertOk()->getContent()))->toContain(route('pricing'), route('support'));
    }
})->with(['privacy', 'terms']);

it('comes back to the page for the app after the question about counting visits', function (): void {
    $this->get(route('privacy', ['view' => 'app', 'lang' => 'nl']))->assertSee('lang=nl&view=app');

    $this->post(route('analytics.objection.store', ['view' => 'app', 'lang' => 'nl']))
        ->assertRedirectContains('view=app');
});

it('tells how to delete the account on the website and in the app', function (): void {
    $this->get(route('support'))
        ->assertOk()
        ->assertSeeHtml('id="delete-account"')
        ->assertSee('On the website: go to Settings')
        ->assertSee('In the Android app: go to Account')
        ->assertSee('stay for seven years, without your name');

    $this->get(route('support', ['lang' => 'nl']))->assertOk()->assertSee('Je DipCatch-account verwijder je zelf');
});

it('names what Google gets from the app', function (): void {
    $this->get(route('privacy'))
        ->assertOk()
        ->assertSee('Firebase Cloud Messaging')
        ->assertSee('Google receives the alert and the push token of your phone')
        ->assertSee('we store the purchase token, your plan, the state of the subscription');
});

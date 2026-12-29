<?php declare(strict_types=1);

use App\Support\PriceAlertApps;

it('says that DipCatch is ours and when the facts were checked', function (string $path, string $disclosure, string $date): void {
    $this->get($path)->assertOk()->assertSee($disclosure)->assertSee($date);
})->with([
    'English' => ['/price-alert-apps', 'DipCatch is ours, so we are not neutral.', '29 December 2026'],
    'Dutch' => ['/nl/prijsalert-apps', 'DipCatch is van ons, dus we zijn niet neutraal.', '29 december 2026'],
]);

it('shows every app in the table and links to the others', function (): void {
    $response = $this->get(route('nl.price-alert-apps'))->assertOk();

    foreach (PriceAlertApps::all() as $app) {
        $response->assertSeeHtml('<th scope="row" class="py-3 pr-6 font-medium">' . e($app['name']) . '</th>');

        if (! $app['ours']) {
            $response->assertSeeHtml('href="' . $app['url'] . '"');
        }
    }
});

it('counts as many apps as it promises', function (): void {
    // "Ten" is written out in the title text, the introduction and the table heading.
    expect(PriceAlertApps::all())->toHaveCount(10)
        ->and(array_filter(PriceAlertApps::all(), static fn (array $app): bool => $app['ours']))->toHaveCount(1);
});

it('takes the limit of the free plan from the config', function (): void {
    config()->set('plans.free.max_products', 33);

    $this->get(route('price-alert-apps'))->assertOk()->assertSee('Free for 33 products');
});

it('describes itself as an article by DipCatch', function (): void {
    $this->get(route('nl.price-alert-apps'))->assertOk()
        ->assertSeeHtml('"@type":"Article"')
        ->assertSeeHtml('"dateModified":"' . PriceAlertApps::CHECKED_ON . '"');
});

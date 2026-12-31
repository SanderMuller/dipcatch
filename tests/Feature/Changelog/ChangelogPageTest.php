<?php declare(strict_types=1);

use App\Models\User;
use App\Support\Changelog;
use App\Support\ChangelogEntry;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;

test('guests cannot open the changelog', function (): void {
    $this->get(route('app.changelog'))
        ->assertRedirect(route('login'));
});

test('the changelog lists entries newest first with their category', function (): void {
    Config::set('changelog.entries', [
        ['date' => '2026-08-01', 'category' => 'fix', 'title' => 'Older fix', 'body' => 'Fixed a thing.'],
        ['date' => '2026-09-15', 'category' => 'shop', 'title' => 'Newer shop', 'body' => "First paragraph.\n\nSecond paragraph."],
        ['date' => '2026-09-01', 'category' => 'pro', 'title' => 'Middle Pro feature', 'body' => 'Pro does more.'],
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('app.changelog'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('changelog')
            ->where('title', "What's new")
            ->has('days', 3)
            ->where('days.0.label', '15 September 2026')
            ->where('days.0.entries.0.category.label', 'New shop')
            ->where('days.0.entries.0.title', 'Newer shop')
            ->where('days.0.entries.0.paragraphs', ['First paragraph.', 'Second paragraph.'])
            ->where('days.1.entries.0.title', 'Middle Pro feature')
            ->where('days.2.entries.0.title', 'Older fix'));
});

test('the changelog groups entries from the same date under one heading', function (): void {
    Config::set('changelog.entries', [
        ['date' => '2026-09-15', 'category' => 'feature', 'title' => 'First of the day', 'body' => 'One.'],
        ['date' => '2026-09-01', 'category' => 'fix', 'title' => 'Earlier day', 'body' => 'Two.'],
        ['date' => '2026-09-15', 'category' => 'fix', 'title' => 'Second of the day', 'body' => 'Three.'],
    ]);

    $days = Changelog::byDate();

    expect($days)->toHaveCount(2)
        ->and(array_map(static fn (ChangelogEntry $entry): string => $entry->title, $days[0]['entries']))->toBe(['First of the day', 'Second of the day'])
        ->and($days[1]['date']->toDateString())->toBe('2026-09-01');

    $this->actingAs(User::factory()->create())
        ->get(route('app.changelog'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->has('days', 2)
            ->where('days.0.entries.0.title', 'First of the day')
            ->where('days.0.entries.1.title', 'Second of the day')
            ->where('days.1.label', '1 September 2026')
            ->where('days.1.entries.0.title', 'Earlier day'));
});

test('the changelog escapes entry text', function (): void {
    Config::set('changelog.entries', [
        ['date' => '2026-09-15', 'category' => 'feature', 'title' => '<b>Bold</b>', 'body' => '<script>alert(1)</script>'],
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('app.changelog'))
        ->assertOk()
        ->assertDontSeeHtml('<script>alert(1)</script>')
        ->assertDontSeeHtml('<b>Bold</b>');
});

test('the changelog says so when it has no entries', function (): void {
    Config::set('changelog.entries', []);

    $this->actingAs(User::factory()->create())
        ->get(route('app.changelog'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('days', []));
});

test('an entry shows its link, its video and its screenshot', function (): void {
    Config::set('changelog.entries', [
        ['date' => '2026-09-15', 'category' => 'feature', 'title' => 'With a video', 'body' => 'B.', 'video' => 'best-buys-here', 'link' => ['route' => 'app.products.index', 'label' => 'Open your products']],
        ['date' => '2026-09-14', 'category' => 'feature', 'title' => 'With a screenshot', 'body' => 'B.', 'image' => ['src' => 'changelog/suggested-shops.png', 'alt' => 'The suggested shops card']],
    ]);

    [$width, $height] = getimagesize(public_path('changelog/suggested-shops.png')) ?: [0, 0];

    $this->actingAs(User::factory()->create())
        ->get(route('app.changelog'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('days.0.entries.0.link', ['label' => 'Open your products', 'url' => route('app.products.index'), 'isInApp' => true])
            ->where('days.0.entries.0.video', ['src' => asset('changelog/best-buys-here.mp4'), 'poster' => asset('changelog/best-buys-here.jpg')])
            ->where('days.0.entries.0.image', null)
            ->where('days.1.entries.0.image', [
                'src' => asset('changelog/suggested-shops.png'),
                'alt' => 'The suggested shops card',
                'size' => ['width' => $width, 'height' => $height],
            ]));
});

test('a link to a public page loads it in full, and an app link navigates in place', function (): void {
    Config::set('changelog.entries', [
        ['date' => '2026-09-15', 'category' => 'shop', 'title' => 'Public', 'body' => 'B.', 'link' => ['route' => 'shops', 'label' => 'See all supported shops']],
        ['date' => '2026-09-14', 'category' => 'feature', 'title' => 'App', 'body' => 'B.', 'link' => ['route' => 'app.billing', 'label' => 'Open Plan & billing']],
    ]);

    [$public, $app] = Changelog::entries();

    expect($public->linkIsInApp())->toBeFalse()
        ->and($app->linkIsInApp())->toBeTrue();
});

test('the extension link opens its Chrome Web Store page', function (): void {
    $this->get(route('extension.chrome'))
        ->assertRedirect('https://chromewebstore.google.com/detail/dipcatch/bhejcelhggkljcaiemdcfonnjnegdnne');
});

test('every committed changelog entry is valid, and its link and media exist', function (): void {
    $entries = Changelog::entries();

    expect($entries)->not->toBeEmpty();

    foreach ($entries as $entry) {
        expect($entry->paragraphs())->not->toBeEmpty();

        if ($entry->link !== null) {
            expect(Route::has($entry->link['route']))->toBeTrue("No route named {$entry->link['route']}");
        }

        if ($entry->video !== null) {
            expect(public_path("changelog/{$entry->video}.mp4"))->toBeFile()
                ->and(public_path("changelog/{$entry->video}.jpg"))->toBeFile();
        }

        if ($entry->image !== null) {
            expect(public_path($entry->image['src']))->toBeFile();
        }
    }
});

test('a malformed changelog entry fails loudly', function (array $row): void {
    Config::set('changelog.entries', [$row]);

    Changelog::entries();
})->with([
    'unknown category' => [['date' => '2026-09-15', 'category' => 'news', 'title' => 'T', 'body' => 'B']],
    'bad date' => [['date' => '15-09-2026', 'category' => 'fix', 'title' => 'T', 'body' => 'B']],
    'impossible date' => [['date' => '2026-02-30', 'category' => 'fix', 'title' => 'T', 'body' => 'B']],
    'empty body' => [['date' => '2026-09-15', 'category' => 'fix', 'title' => 'T', 'body' => ' ']],
    'a video and an image' => [['date' => '2026-09-15', 'category' => 'feature', 'title' => 'T', 'body' => 'B', 'video' => 'a', 'image' => ['src' => 'a.png', 'alt' => 'A']]],
    'a video path, not a slug' => [['date' => '2026-09-15', 'category' => 'feature', 'title' => 'T', 'body' => 'B', 'video' => '../a.mp4']],
    'a link without a label' => [['date' => '2026-09-15', 'category' => 'feature', 'title' => 'T', 'body' => 'B', 'link' => ['route' => 'app.dashboard']]],
    'an image without alt text' => [['date' => '2026-09-15', 'category' => 'feature', 'title' => 'T', 'body' => 'B', 'image' => ['src' => 'a.png', 'alt' => '']]],
])->throws(InvalidArgumentException::class);

<?php declare(strict_types=1);

use App\Enums\WebFindingStatus;
use App\Jobs\RecheckWebFinding;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Models\WebShopFinding;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Cache::flush();
    Http::preventStrayRequests();
});

/**
 * @param  array<model-property<WebShopFinding>, mixed>  $attributes
 */
function suggestedPage(array $attributes = [], bool $active = true): WebShopFinding
{
    $product = Product::factory()->for(User::factory()->create())->create(['title' => 'Coffee beans 1 kg', 'currency' => 'EUR', 'active' => $active]);
    Shop::factory()->for($product)->create(['url' => 'https://tracked.test/p/1', 'host' => 'tracked.test', 'pack_quantity' => '1000.00', 'pack_unit' => 'g']);
    $product->refresh();

    return WebShopFinding::query()->forceCreate([
        'product_id' => $product->id,
        'url' => 'https://shop.example.com/p/1',
        'url_hash' => hash('sha256', 'shop.example.com' . $product->id),
        'host' => 'shop.example.com',
        'add_url' => 'https://shop.example.com/p/1',
        'search_title' => 'Coffee beans 1 kg',
        'page_title' => 'Coffee beans 1 kg',
        'page_price' => '17.49',
        'page_currency' => 'EUR',
        'read_at' => now()->subDays(8),
        'variant_key' => 'dark-roast',
        'second_chance' => 0.9,
        'status' => WebFindingStatus::Proposed,
        'fingerprint' => WebShopFinding::fingerprintFor($product),
        ...$attributes,
    ])->refresh();
}

it('queues the suggestions last read over a week ago, and no others', function (): void {
    Queue::fake();
    $due = suggestedPage();
    $triedLongAgo = suggestedPage(['next_attempt_at' => now()->subHour()]);
    suggestedPage(['read_at' => now()->subDays(6)]);
    suggestedPage(['next_attempt_at' => now()->addDay()]);
    suggestedPage(['dismissed_at' => now()]);
    suggestedPage(['status' => WebFindingStatus::Declined]);
    suggestedPage(active: false);

    $this->artisan('dipcatch:recheck-suggested-shops')->assertSuccessful();

    Queue::assertPushedTimes(RecheckWebFinding::class, 2);
    Queue::assertPushed(static fn (RecheckWebFinding $job): bool => $job->findingId === $due->id);
    Queue::assertPushed(static fn (RecheckWebFinding $job): bool => $job->findingId === $triedLongAgo->id);
});

it('stops suggesting a page that is gone', function (): void {
    $finding = suggestedPage();
    Http::fake(['https://shop.example.com/robots.txt' => Http::response('', 404), $finding->url => Http::response('', 404)]);

    dispatch_sync(new RecheckWebFinding($finding->id));

    expect($finding->refresh())->status->toBe(WebFindingStatus::Unreadable)->failure->toBe('gone');
});

it('keeps suggesting a page that still sells the product, with its price of today', function (): void {
    $finding = suggestedPage(['variant_key' => null]);
    Http::fake(fakeJsonLdOffer('https://shop.example.com/p/1', '15.99', name: 'Coffee beans 1 kg'));

    dispatch_sync(new RecheckWebFinding($finding->id));

    expect($finding->refresh())
        ->status->toBe(WebFindingStatus::Proposed)
        ->page_price->toBe('15.99')
        ->second_chance->toBe(0.9)
        ->and($finding->read_at?->isToday())->toBeTrue();
});

it('keeps a suggestion as it was when the shop does not answer, and tries again later', function (int $status, int $days): void {
    $this->freezeSecond();
    $finding = suggestedPage();
    $readAt = $finding->read_at;
    Http::fake(['https://shop.example.com/robots.txt' => Http::response('', 404), $finding->url => Http::response('', $status)]);

    dispatch_sync(new RecheckWebFinding($finding->id));

    expect($finding->refresh())
        ->status->toBe(WebFindingStatus::Proposed)
        ->page_price->toBe('17.49')
        ->variant_key->toBe('dark-roast')
        ->read_at->toEqual($readAt)
        ->next_attempt_at->toEqual(now()->addDays($days));
})->with([
    'a server problem, the next day' => [503, 1],
    'a wall, a week later' => [403, 7],
]);

it('leaves a suggestion made for an older title to discovery, without reading the page', function (): void {
    $finding = suggestedPage(['fingerprint' => 'older']);

    dispatch_sync(new RecheckWebFinding($finding->id));

    Http::assertNothingSent();
    expect($finding->refresh())->status->toBe(WebFindingStatus::Proposed)->next_attempt_at->not->toBeNull();
});

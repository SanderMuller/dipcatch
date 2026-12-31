<?php declare(strict_types=1);

use App\Enums\WebDiscoveryState;
use App\Enums\WebFindingStatus;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Models\WebDiscovery;
use App\Models\WebShopFinding;
use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    Cache::flush();
});

function webSuggestionProduct(bool $shopChecks = true): Product
{
    $user = User::factory()->create(['shop_checks' => $shopChecks]);
    subscribeUser($user);

    $product = Product::factory()->for($user)->create(['title' => 'Douwe Egberts Aroma Rood bonen 1 kg', 'currency' => 'EUR']);
    Shop::factory()->for($product)->create(['url' => 'https://tracked.test/p/1', 'host' => 'tracked.test', 'pack_quantity' => '1000.00', 'pack_unit' => 'g']);

    return $product->refresh();
}

/**
 * @param  array<model-property<WebShopFinding>, mixed>  $attributes
 */
function proposedFinding(Product $product, string $host, array $attributes = []): WebShopFinding
{
    return WebShopFinding::query()->forceCreate([
        'product_id' => $product->id,
        'url' => "https://{$host}/p/1",
        'url_hash' => hash('sha256', $host),
        'host' => $host,
        'add_url' => "https://{$host}/p/1",
        'served_host' => $host,
        'search_title' => 'Douwe Egberts Aroma Rood bonen 1kg',
        'page_title' => 'Douwe Egberts Aroma Rood 1 kilo bonen',
        'page_pack_quantity' => '1000.000',
        'page_pack_unit' => 'g',
        'page_price' => '17.49',
        'page_currency' => 'EUR',
        'read_at' => now()->setDate(2026, 9, 30),
        'second_chance' => 0.9,
        'status' => WebFindingStatus::Proposed,
        'fingerprint' => WebShopFinding::fingerprintFor($product),
        ...$attributes,
    ]);
}

it('shows a proposed web suggestion with its checked price and unit price', function (): void {
    $product = webSuggestionProduct();
    proposedFinding($product, 'koffiehenk.nl');

    $web = shopSuggestions($product)['web'];

    expect($web)->toHaveCount(1)
        ->and($web[0]['shop'])->toMatchArray(['name' => 'koffiehenk.nl', 'host' => 'koffiehenk.nl'])
        ->and($web[0])->toMatchArray([
            'title' => 'Douwe Egberts Aroma Rood 1 kilo bonen',
            'unitPrice' => '€17.49 /kg',
            'price' => '€17.49 for 1 kg when checked on 30 Sep',
            'match' => 'same product, checked by AI',
        ]);
});

it('hides web suggestions from an owner without shop checks', function (): void {
    $product = webSuggestionProduct(shopChecks: false);
    proposedFinding($product, 'koffiehenk.nl');

    expect(shopSuggestions($product)['web'])->toBeEmpty();
});

it('drops a suggestion once its shop is tracked, and keeps the others', function (): void {
    $product = webSuggestionProduct();
    proposedFinding($product, 'koffiehenk.nl');
    proposedFinding($product, 'koffiezone.nl');

    // Adding one suggested shop, with a barcode the product did not have.
    Shop::factory()->for($product)->create(['url' => 'https://koffiehenk.nl/p/1', 'host' => 'koffiehenk.nl', 'pack_quantity' => '1000.00', 'pack_unit' => 'g', 'gtin' => '8711000000099']);

    expect(array_column(shopSuggestions($product)['web'], 'url'))->toBe(['https://koffiezone.nl/p/1']);
});

it('hands the read address to the add-shop form', function (): void {
    $product = webSuggestionProduct();
    $finding = proposedFinding($product, 'koffiehenk.nl', ['add_url' => 'https://koffiehenk.nl/moved']);

    expect(shopSuggestions($product)['web'][0])->toMatchArray(['id' => $finding->id, 'url' => 'https://koffiehenk.nl/moved']);
});

it('hides a web suggestion on this product', function (): void {
    $product = webSuggestionProduct();
    $finding = proposedFinding($product, 'koffiehenk.nl');
    $this->actingAs($product->user()->sole());

    $this->post(route('app.products.findings.dismiss', [$product, $finding]))->assertRedirect();

    expect($finding->refresh()->dismissed_at)->not->toBeNull()
        ->and(shopSuggestions($product)['web'])->toBeEmpty();
});

it('answers 404 for a finding of another product', function (): void {
    $product = webSuggestionProduct();
    $other = webSuggestionProduct();
    $theirs = proposedFinding($other, 'koffiehenk.nl');
    $this->actingAs($product->user()->sole());

    $this->post(route('app.products.findings.dismiss', [$product, $theirs]))->assertNotFound();
    $this->post(route('app.products.findings.dismiss', [$other, $theirs]))->assertNotFound();

    expect($theirs->refresh()->dismissed_at)->toBeNull();
});

it('says it is looking while discovery is queued, and how often to ask: often in the first minute, then less, then not', function (): void {
    $product = webSuggestionProduct();
    WebDiscovery::markQueued($product);

    expect(shopSuggestions($product))
        ->discovery->running->toBeTrue()
        ->polling->toBe(['fastEvery' => 3, 'fastFor' => 60, 'every' => 15, 'for' => 300]);
});

it('times the progress bar from the queued search', function (): void {
    $product = webSuggestionProduct();
    WebDiscovery::markQueued($product);
    $this->travel(40)->seconds();

    expect(shopSuggestions($product)['discovery'])->toMatchArray(['running' => true, 'startedSecondsAgo' => 40]);
});

it('times the bar from when the panel opened for a search queued long ago', function (): void {
    $product = webSuggestionProduct();
    WebDiscovery::markQueued($product);
    $this->travel(2)->hours();

    expect(shopSuggestions($product)['discovery'])->toMatchArray(['running' => true, 'startedSecondsAgo' => null]);
});

it('shows a suggestion that turns proposed while the panel is open', function (): void {
    $product = webSuggestionProduct();
    WebDiscovery::markQueued($product);

    expect(shopSuggestions($product)['web'])->toBeEmpty();

    proposedFinding($product, 'koffiehenk.nl');
    WebDiscovery::mark($product, WebDiscoveryState::Done);

    expect(shopSuggestions($product))
        ->web->toHaveCount(1)
        ->discovery->running->toBeFalse();
});

it('does not show a finding checked against another pack size or a removed barcode', function (): void {
    $product = webSuggestionProduct();
    proposedFinding($product, 'stale.test', ['fingerprint' => str_repeat('0', 64)]);
    proposedFinding($product, 'gone.test', ['checked_gtins' => ['8711000000001']]);

    expect(shopSuggestions($product)['web'])->toBeEmpty();
});

it('says a barcode match is a barcode match, not an AI check', function (): void {
    $product = webSuggestionProduct();
    Shop::factory()->for($product)->create(['host' => 'other.test', 'gtin' => '8711000000007', 'pack_quantity' => '1000.00', 'pack_unit' => 'g']);
    proposedFinding($product->refresh(), 'koffiehenk.nl', ['matched_gtin' => '8711000000007', 'checked_gtins' => ['8711000000007']]);

    expect(shopSuggestions($product)['web'][0]['match'])->toBe('same barcode as your product');
});

it('has nothing more to say only once discovery is done, and then gives both lists', function (): void {
    seedChains();
    // A fresh catalogue without a match, so the panel may say it found nothing.
    seedRow('spar', 'Unrelated washing powder', '1 kg', '4.99');
    $product = webSuggestionProduct();

    WebDiscovery::markQueued($product);
    expect(shopSuggestions($product))->catalogue->toBeEmpty()->catalogueUsable->toBeTrue()->discovery->running->toBeTrue();

    WebDiscovery::mark($product, WebDiscoveryState::Done);
    expect(shopSuggestions($product))->catalogue->toBeEmpty()->catalogueUsable->toBeTrue()->discovery->running->toBeFalse();

    seedRow('spar', 'Douwe Egberts Aroma Rood bonen 1 kg', '1 kg', '17.99', link: 'de-aroma-rood/');
    proposedFinding($product, 'koffiehenk.nl');

    expect(array_column(array_column(shopSuggestions($product)['catalogue'], 'shop'), 'name'))->toBe(['SPAR'])
        ->and(array_column(array_column(shopSuggestions($product)['web'], 'shop'), 'name'))->toBe(['koffiehenk.nl']);
});

it('keeps looking while a current finding still waits for its second check', function (): void {
    $product = webSuggestionProduct();
    WebDiscovery::mark($product, WebDiscoveryState::Done);
    proposedFinding($product, 'koffiehenk.nl', ['status' => WebFindingStatus::Read]);

    expect(shopSuggestions($product)['discovery']['running'])->toBeTrue();
});

<?php declare(strict_types=1);

use App\Actions\Shops\ShopDraft;
use App\Actions\Tracking\FindOwnProductMatches;
use App\Actions\Tracking\MatchKind;
use App\Actions\Tracking\MatchResult;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;

function pageDraft(string $url = 'https://shop.example.com/p/1', ?string $title = 'Demo Item', ?string $gtin = null, string $currency = 'EUR', ?string $variantKey = null): ShopDraft
{
    return new ShopDraft(
        url: $url,
        adapterKey: 'jsonld',
        price: '10.00',
        currency: $currency,
        inStock: true,
        gtin: $gtin,
        variantKey: $variantKey,
        title: $title,
    );
}

/**
 * @return list<string>
 */
function matchedTitles(MatchResult $result): array
{
    return array_map(fn (Product $product): string => $product->title, $result->products);
}

test('a page already on one of the users products is tracked', function (): void {
    $me = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $me->id, 'title' => 'Airfryer']);
    Shop::factory()->for($product)->create(['url' => 'https://shop.example.com/p/1']);

    // Other spelling of the same page: www and a trailing slash.
    $result = app(FindOwnProductMatches::class)($me, pageDraft('https://www.shop.example.com/p/1/'));

    expect($result->kind)->toBe(MatchKind::Tracked)
        ->and(matchedTitles($result))->toBe(['Airfryer']);
});

test('a tracked variant does not mark another variant of the page as tracked', function (): void {
    $me = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $me->id, 'title' => 'Shirt red']);
    Shop::factory()->for($product)->create(['url' => 'https://shop.example.com/p/1', 'variant_key' => 'red', 'gtin' => null]);

    $matcher = app(FindOwnProductMatches::class);

    expect($matcher($me, pageDraft(title: 'Unrelated', variantKey: 'blue'))->kind)->toBe(MatchKind::None)
        ->and($matcher($me, pageDraft(title: 'Unrelated', variantKey: null))->kind)->toBe(MatchKind::None)
        ->and($matcher($me, pageDraft(title: 'Unrelated', variantKey: 'red'))->kind)->toBe(MatchKind::Tracked)
        ->and($matcher->trackedShops($me, 'https://shop.example.com/p/1', anyVariant: true))->toHaveCount(1);
});

test('one product with the same barcode is a strong match, leading zeros ignored', function (): void {
    $me = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $me->id, 'title' => 'Koffie', 'currency' => 'EUR']);
    Shop::factory()->for($product)->create(['url' => 'https://other.example.com/k', 'gtin' => '08711000123456']);

    $result = app(FindOwnProductMatches::class)($me, pageDraft(title: 'Something else', gtin: '8711000123456'));

    expect($result->kind)->toBe(MatchKind::Strong)
        ->and(matchedTitles($result))->toBe(['Koffie']);
});

test('two products with the same barcode ask the user to choose', function (): void {
    $me = User::factory()->create();

    foreach (['Koffie A', 'Koffie B'] as $title) {
        $product = Product::factory()->create(['user_id' => $me->id, 'title' => $title, 'currency' => 'EUR']);
        Shop::factory()->for($product)->create(['gtin' => '8711000123456']);
    }

    $result = app(FindOwnProductMatches::class)($me, pageDraft(gtin: '8711000123456'));

    expect($result->kind)->toBe(MatchKind::Choose)
        ->and($result->products)->toHaveCount(2);
});

test('a similar title proposes candidates, never a strong match', function (): void {
    $me = User::factory()->create();
    Product::factory()->create(['user_id' => $me->id, 'title' => 'Sony WH-1000XM4 koptelefoon', 'currency' => 'EUR']);
    Product::factory()->create(['user_id' => $me->id, 'title' => 'Tuinslang 20 meter', 'currency' => 'EUR']);

    $result = app(FindOwnProductMatches::class)($me, pageDraft(title: 'Sony WH-1000XM5 koptelefoon'));

    expect($result->kind)->toBe(MatchKind::Choose)
        ->and(matchedTitles($result))->toBe(['Sony WH-1000XM4 koptelefoon']);
});

test('candidates are capped at three, best first', function (): void {
    $me = User::factory()->create();

    foreach (['Philips Airfryer XL', 'Philips Airfryer XXL', 'Philips Airfryer Essential', 'Philips Airfryer Compact'] as $title) {
        Product::factory()->create(['user_id' => $me->id, 'title' => $title, 'currency' => 'EUR']);
    }

    $result = app(FindOwnProductMatches::class)($me, pageDraft(title: 'Philips Airfryer XL'));

    expect($result->products)->toHaveCount(3)
        ->and($result->products[0]->title)->toBe('Philips Airfryer XL');
});

test('no barcode and no similar title is no match', function (): void {
    $me = User::factory()->create();
    Product::factory()->create(['user_id' => $me->id, 'title' => 'Tuinslang 20 meter', 'currency' => 'EUR']);

    expect(app(FindOwnProductMatches::class)($me, pageDraft(title: 'Philips Airfryer XL'))->kind)->toBe(MatchKind::None);
});

test('products in another currency are never candidates', function (): void {
    $me = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $me->id, 'title' => 'Philips Airfryer XL', 'currency' => 'GBP']);
    Shop::factory()->for($product)->create(['gtin' => '8711000123456', 'currency' => 'GBP']);

    expect(app(FindOwnProductMatches::class)($me, pageDraft(title: 'Philips Airfryer XL', gtin: '8711000123456'))->kind)
        ->toBe(MatchKind::None);
});

test('another users products never match', function (): void {
    $me = User::factory()->create();
    $theirs = Product::factory()->create(['title' => 'Philips Airfryer XL', 'currency' => 'EUR']);
    Shop::factory()->for($theirs)->create(['url' => 'https://shop.example.com/p/1', 'gtin' => '8711000123456']);

    expect(app(FindOwnProductMatches::class)($me, pageDraft(title: 'Philips Airfryer XL', gtin: '8711000123456'))->kind)
        ->toBe(MatchKind::None);
});

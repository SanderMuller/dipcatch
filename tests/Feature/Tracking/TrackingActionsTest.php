<?php declare(strict_types=1);

use App\Actions\Tracking\ConfirmNewProduct;
use App\Actions\Tracking\ConfirmShop;
use App\Actions\Tracking\DuplicateShop;
use App\Actions\Tracking\PreviewNewProduct;
use App\Actions\Tracking\PreviewShopForProduct;
use App\Billing\PlanLimitReached;
use App\Enums\ProbeFailure;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Support\Drafts\DraftFailure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    Cache::flush();
    RateLimiter::clear('dipcatch:fetcher:host:shop.example.com');
    Http::preventStrayRequests();
});

test('a new-product preview confirms into one product with the page title', function (): void {
    Http::fake(fakeJsonLdOffer());
    $me = User::factory()->create();

    $preview = app(PreviewNewProduct::class)($me, 'https://shop.example.com/p/1');

    expect($preview->isSuccess())->toBeTrue()
        ->and($preview->snapshot['title'] ?? null)->toBe('Demo Item')
        ->and($me->products()->count())->toBe(0);

    $product = app(ConfirmNewProduct::class)($me, (string) $preview->draft);

    expect($product)->toBeInstanceOf(Product::class)
        ->and($product->title)->toBe('Demo Item')
        ->and($product->shops)->toHaveCount(1);
});

test('a new-product draft is spent after one confirm', function (): void {
    Http::fake(fakeJsonLdOffer());
    $me = User::factory()->create();

    $draft = (string) app(PreviewNewProduct::class)($me, 'https://shop.example.com/p/1')->draft;
    app(ConfirmNewProduct::class)($me, $draft);

    expect(app(ConfirmNewProduct::class)($me, $draft))->toBe(DraftFailure::Spent)
        ->and($me->products()->count())->toBe(1);
});

test('a failed probe returns the reason and no draft', function (): void {
    Http::fake(['https://shop.example.com/*' => Http::response('<html><body>nothing</body></html>')]);
    $me = User::factory()->create();

    $preview = app(PreviewNewProduct::class)($me, 'https://shop.example.com/p/1');

    expect($preview->isSuccess())->toBeFalse()
        ->and($preview->draft)->toBeNull()
        ->and($preview->outcome->errorCode)->toBe(ProbeFailure::ExtractionFailed);
});

test('a new product over the plan limit is refused', function (): void {
    Http::fake(fakeJsonLdOffer());
    Config::set('plans.free.max_products', 0);
    $me = User::factory()->create();

    $draft = (string) app(PreviewNewProduct::class)($me, 'https://shop.example.com/p/1')->draft;

    expect(fn () => app(ConfirmNewProduct::class)($me, $draft))->toThrow(PlanLimitReached::class);
});

test('a shop preview reports a different pack size as values', function (): void {
    Http::fake(fakeJsonLdOffer(name: 'Demo Item 500 g'));
    $me = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $me->id, 'currency' => 'EUR']);
    Shop::factory()->for($product)->create(['pack_quantity' => '250', 'pack_unit' => 'g']);

    $preview = app(PreviewShopForProduct::class)($me, $product->load('shops'), 'https://shop.example.com/p/1');

    expect($preview->isSuccess())->toBeTrue()
        ->and($preview->packSizeMismatch?->page->quantity)->toEqual(500.0)
        ->and($preview->packSizeMismatch?->product?->quantity)->toEqual(250.0);
});

test('a shop that differs from one on the product only by www is a duplicate, not a crash', function (): void {
    Http::fake(['https://www.shop.example.com/*' => Http::response(jsonLdPage(title: 'Demo Item'))]);
    $me = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $me->id, 'currency' => 'EUR']);

    $preview = app(PreviewShopForProduct::class)($me, $product, 'https://www.shop.example.com/p/1');
    expect($preview->isSuccess())->toBeTrue();

    // Written by someone else after the preview: same page, other spelling.
    Shop::factory()->for($product)->create(['url' => 'https://shop.example.com/p/1']);

    expect(fn () => app(ConfirmShop::class)($me, $product, (string) $preview->draft))->toThrow(DuplicateShop::class)
        ->and($product->shops()->count())->toBe(1);
});

test('keeping a link that is already on the product says which kind it is', function (): void {
    $me = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $me->id]);
    Shop::factory()->for($product)->create(['url' => 'https://shop.example.com/p/1']);

    try {
        app(ConfirmShop::class)->keepAsLink($product, 'https://shop.example.com/p/1/');
        $this->fail('Expected a duplicate.');
    } catch (DuplicateShop $duplicate) {
        expect($duplicate->existingIsReference())->toBeFalse();
    }
});

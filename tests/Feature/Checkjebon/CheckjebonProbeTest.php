<?php declare(strict_types=1);

use App\Actions\Shops\ProbeBudget;
use App\Actions\Shops\ProbeShopUrl;
use App\Enums\ProbeFailure;
use App\Models\CheckjebonPrice;
use App\Models\PriceCheck;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\Http;

function seedAhRow(string $externalId = 'wi257', string $name = 'AH Kruiden roomkaas', string $price = '1.25'): void
{
    CheckjebonPrice::query()->create([
        'supermarket' => 'ah',
        'external_id' => $externalId,
        'name' => $name,
        'price' => $price,
        'size' => '125 g',
        'refreshed_at' => now(),
    ]);
}

test('probe resolves an AH URL via the mobile API with the bonus price', function (): void {
    Http::fake(ahApiProductFakes(currentPrice: '1.69', priceBeforeBonus: '2.19'));
    Http::preventStrayRequests();
    $user = User::factory()->create();

    $outcome = app(ProbeShopUrl::class)(null, 'https://www.ah.nl/producten/product/wi526381/lay-s-naturel?utm_source=x', $user);

    expect($outcome->isSuccess())->toBeTrue()
        ->and($outcome->adapterKey)->toBe('ah-api')
        ->and($outcome->snapshot?->title)->toBe("Lay's Naturel")
        ->and($outcome->snapshot?->price)->toBe('1.69')
        ->and($outcome->snapshot?->raw['is_bonus'] ?? null)->toBeTrue()
        ->and($outcome->host)->toBe('ah.nl');
});

test('probe falls back to the dataset when the AH API is down', function (): void {
    Http::fake(ahApiDownFakes());
    Http::preventStrayRequests();
    seedAhRow();
    $user = User::factory()->create();

    $outcome = app(ProbeShopUrl::class)(null, 'https://www.ah.nl/producten/product/wi257/ah-kruiden-roomkaas?utm_source=x', $user);

    expect($outcome->isSuccess())->toBeTrue()
        ->and($outcome->adapterKey)->toBe('checkjebon')
        ->and($outcome->snapshot?->title)->toBe('AH Kruiden roomkaas')
        ->and($outcome->snapshot?->price)->toBe('1.25')
        ->and($outcome->host)->toBe('ah.nl');
});

test('bulk adding from the dataset is not throttled by the per-user probe budget', function (): void {
    // The live AH API spends from the budget, but past it the probe reads the
    // dataset instead, which costs nothing.
    Http::fake(ahApiDownFakes());
    seedAhRow();
    $user = User::factory()->create();

    for ($probe = 1; $probe <= ProbeBudget::PER_MINUTE + 5; $probe++) {
        $outcome = app(ProbeShopUrl::class)(null, 'https://www.ah.nl/producten/product/wi257/x', $user);
        expect($outcome->isSuccess())->toBeTrue();
    }

    Http::assertSentCount(ProbeBudget::PER_MINUTE);
});

test('AH product missing from the dataset fails with not_in_dataset', function (): void {
    Http::fake(ahApiDownFakes());
    seedAhRow();
    $user = User::factory()->create();

    $outcome = app(ProbeShopUrl::class)(null, 'https://www.ah.nl/producten/product/wi999999/unknown', $user);

    expect($outcome->isFailed())->toBeTrue()
        ->and($outcome->errorCode)->toBe(ProbeFailure::NotInDataset)
        ->and($outcome->context)->toBe(['reason' => 'not_in_dataset'])
        ->and($outcome->shouldOfferManualSelector())->toBeFalse();
});

test('lidl.nl URLs probe over the network through the Lidl adapter', function (): void {
    // The URL keeps its `www.` host: that is what the shop serves.
    Http::fake([
        'https://www.lidl.nl/robots.txt' => Http::response('', 404),
        'https://www.lidl.nl/*' => Http::response(lidlPage(), 200),
    ]);
    Http::preventStrayRequests();
    $user = User::factory()->create();

    $outcome = app(ProbeShopUrl::class)(null, 'https://www.lidl.nl/p/lay-s/p10033095', $user);

    expect($outcome->isSuccess())->toBeTrue()
        ->and($outcome->adapterKey)->toBe('lidl')
        ->and($outcome->snapshot?->price)->toBe('1.99')
        ->and($outcome->snapshot?->packSize)->toBe('370 g');
});

test('currency mismatch still fires when adding to a non-EUR product', function (): void {
    Http::fake(ahApiDownFakes());
    seedAhRow();
    $product = Product::factory()->create(['currency' => 'USD']);
    $user = User::factory()->create();

    $outcome = app(ProbeShopUrl::class)($product, 'https://www.ah.nl/producten/product/wi257/x', $user);

    expect($outcome->errorCode)->toBe(ProbeFailure::CurrencyMismatch)
        ->and($outcome->context)->toBe(['expected' => 'USD', 'actual' => 'EUR']);
});

test('create-from-URL flow creates product + shop + check from a seeded dataset row', function (): void {
    Http::fake(ahApiDownFakes());
    seedAhRow(price: '55.00');
    $user = User::factory()->create();
    $this->actingAs($user);

    $probe = probeShop('https://www.ah.nl/producten/product/wi257/ah-kruiden-roomkaas')
        ->assertJsonPath('state', 'preview')
        ->assertJsonPath('preview.title', 'AH Kruiden roomkaas')
        ->assertJsonPath('preview.imageUrl', null);
    trackProbedProduct($probe)->assertSessionHasNoErrors();

    $product = Product::query()->where('user_id', $user->id)->first();
    expect($product)->not->toBeNull()
        ->and($product->currency)->toBe('EUR')
        ->and($product->image_url)->toBeNull();

    $shop = Shop::query()->where('product_id', $product->id)->first();
    expect($shop->adapter_key)->toBe('checkjebon')
        ->and((string) $shop->current_price)->toBe('55.00')
        ->and($shop->host)->toBe('ah.nl')
        ->and(PriceCheck::query()->where('shop_id', $shop->id)->count())->toBe(1);
});

test('add-shop-mode probe on an EUR product succeeds from the dataset', function (): void {
    Http::fake(ahApiDownFakes());
    seedAhRow();
    $product = Product::factory()->create(['currency' => 'EUR']);
    $user = User::factory()->create();

    $outcome = app(ProbeShopUrl::class)($product, 'https://www.ah.nl/producten/product/wi257/x', $user);

    expect($outcome->isSuccess())->toBeTrue()
        ->and($outcome->adapterKey)->toBe('checkjebon')
        ->and($outcome->snapshot?->price)->toBe('1.25');
});

test('the AH probe transports salesUnitSize and confirm stores it', function (): void {
    Http::fake(ahApiProductFakes(currentPrice: '1.69', salesUnitSize: '200 g'));
    Http::preventStrayRequests();
    $this->actingAs(User::factory()->create());

    $probe = probeShop('https://www.ah.nl/producten/product/wi526381/lay-s-naturel')
        ->assertJsonPath('preview.size', '200 g')
        ->assertJsonPath('preview.unitPrice', '€8.45 /kg');
    trackProbedProduct($probe)->assertSessionHasNoErrors();

    $shop = Shop::query()->firstOrFail();
    expect((string) $shop->pack_quantity)->toBe('200.00')
        ->and($shop->pack_unit)->toBe('g')
        ->and($shop->unitPrice())->toBe('8.4500')
        ->and($shop->unitPriceLabel())->toBe('/kg');
});

test('the dataset probe transports the dataset size and confirm stores it', function (): void {
    Http::fake(ahApiDownFakes());
    seedAhRow();
    $this->actingAs(User::factory()->create());

    $probe = probeShop('https://www.ah.nl/producten/product/wi257/ah-kruiden-roomkaas')->assertJsonPath('preview.size', '125 g');
    trackProbedProduct($probe)->assertSessionHasNoErrors();

    $shop = Shop::query()->firstOrFail();
    expect((string) $shop->pack_quantity)->toBe('125.00')
        ->and($shop->pack_unit)->toBe('g');
});

/**
 * The three `not_in_dataset` reasons each have their own sentence, and they
 * are the only ones that come from a context value rather than from the
 * error code. The action-level tests above stop at `$outcome->context`.
 */
test('a dataset URL with no product id explains that, not the generic miss', function (): void {
    Http::fake(ahApiDownFakes());
    seedAhRow();
    $this->actingAs(User::factory()->create());

    // An AH category page: the host is dataset-served, but no `wi<digits>`
    // segment means no product id to look up.
    $error = probeShop('https://www.ah.nl/producten/zuivel')
        ->assertJsonPath('state', 'error')
        ->assertJsonPath('error.code', 'not_in_dataset')
        ->json('error.message');

    expect($error)->toContain('No product id found in that URL.')->not->toContain('not in the daily price dataset');
});

test('an unloaded dataset says to load it rather than blaming the product', function (): void {
    Http::fake(ahApiDownFakes());
    // No seedAhRow(): the table is empty, which is an operator problem and
    // not a statement about this product.
    $this->actingAs(User::factory()->create());

    $error = probeShop('https://www.ah.nl/producten/product/wi257/ah-kruiden-roomkaas')->assertJsonPath('state', 'error')->json('error.message');

    expect($error)
        ->toContain('The daily price dataset has not been loaded yet.')
        ->toContain('php artisan dipcatch:refresh-checkjebon')
        ->not->toContain('not in the daily price dataset');
});

test('a product missing from a loaded dataset gets the generic miss', function (): void {
    Http::fake(ahApiDownFakes());
    seedAhRow();
    $this->actingAs(User::factory()->create());

    $error = probeShop('https://www.ah.nl/producten/product/wi999999/unknown')->assertJsonPath('state', 'error')->json('error.message');

    expect($error)
        ->toContain('This product is not in the daily price dataset (checkjebon.nl).')
        ->not->toContain('No product id found')
        ->not->toContain('has not been loaded yet');
});

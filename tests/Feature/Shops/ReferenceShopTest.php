<?php declare(strict_types=1);

use App\Actions\Shops\KeepShopAsLink;
use App\Billing\PlanLimitReached;
use App\Console\Commands\RecheckActiveShopsCommand;
use App\Enums\ShopKind;
use App\Jobs\CheckShopPrice;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

/**
 * Finding which shops sell a thing is the slow part. When one refused to be
 * read that work was discarded, and the next session repeated it. A reference
 * shop is that research kept — a link, never a price.
 */
function keptLink(Product $product, string $url = 'https://www.bol.com/nl/nl/p/thing/9200000000000001/'): Shop
{
    return app(KeepShopAsLink::class)($product, $url, 'blocked');
}

test('a kept link holds no price and is marked as a link', function (): void {
    $shop = keptLink(Product::factory()->create(['currency' => 'EUR']));

    expect($shop->kind)->toBe(ShopKind::Reference)
        ->and($shop->isReference())->toBeTrue()
        ->and($shop->current_price)->toBeNull()
        ->and($shop->unreadable_reason)->toBe('blocked')
        // Never read, so no failure to its name. A count here would be judged
        // by `dead_after` and the row would switch itself off.
        ->and($shop->consecutive_failures)->toBe(0);
});

test('a kept link never reaches either answer', function (): void {
    $product = Product::factory()->create(['currency' => 'EUR']);

    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1'])
        ->forceFill(['currency' => 'EUR', 'current_price' => '2.00', 'pack_quantity' => '100.00', 'pack_unit' => 'g'])->save();

    keptLink($product);
    $product->refresh()->recomputeCheapestShop();

    expect($product->refresh()->cheapestShop?->host)->toBe('ah.nl')
        ->and($product->bestValueShop()?->host)->toBe('ah.nl')
        ->and($product->lowestOutlayShop()?->host)->toBe('ah.nl');
});

test('a product whose only shop is a link has no price and still renders', function (): void {
    // The state a product is in while its research is ahead of its coverage.
    $product = Product::factory()->create(['currency' => 'EUR']);
    keptLink($product);

    $product->refresh()->recomputeCheapestShop();

    expect($product->refresh()->cheapest_price)->toBeNull()
        ->and($product->bestValueShop())->toBeNull()
        ->and($product->comparablePacks()->hasComparisonUnit())->toBeFalse();
});

test('a tracked shop on the same product is still rechecked', function (): void {
    // The exclusion is the kind, not the product.
    Queue::fake();

    $product = Product::factory()->for(User::factory())->create(['currency' => 'EUR', 'active' => true]);
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1'])
        ->forceFill(['currency' => 'EUR', 'current_price' => '2.00', 'last_checked_at' => null])->save();
    keptLink($product);

    $this->artisan(RecheckActiveShopsCommand::class)->assertSuccessful();

    Queue::assertPushed(CheckShopPrice::class, 1);
});

test('a kept link counts against the shop limit', function (): void {
    // It occupies a place on the product, shows wherever shops are listed,
    // and costs a fetch every time it is retried. Letting it in free would
    // also be the hard direction to reverse.
    config()->set('plans.free.max_shops_per_product', 1);

    $product = Product::factory()->for(User::factory())->create(['currency' => 'EUR']);
    keptLink($product);

    expect(fn (): Shop => keptLink($product, 'https://www.etos.nl/p/2'))
        ->toThrow(PlanLimitReached::class);
});

test('the add form offers to keep a page it could not read', function (): void {
    // Finding a shop that sells the thing is the slow part, and this is the
    // moment that work would otherwise be thrown away.
    Http::fake([
        'https://shop.test/robots.txt' => Http::response('', 404),
        'https://shop.test/p/1' => Http::response('nope', 403),
    ]);

    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['currency' => 'EUR']);

    $this->actingAs($user);

    $token = probeShop('https://shop.test/p/1', $product)->assertJsonPath('error.code', 'blocked')->json('error.linkToken');
    $this->post(route('app.products.shops.keep-link', $product), ['token' => $token])->assertSessionHasNoErrors();

    $shop = $product->refresh()->shops->sole();

    expect($shop->isReference())->toBeTrue()
        ->and($shop->unreadable_reason)->toBe('blocked');
});

test('a wall that clears in seconds is not offered as a link', function (): void {
    // A rate limit is "wait a moment", not a shop that refuses to be read.
    // Offering a permanent second-class row there would turn a pause into a
    // decision.
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['currency' => 'EUR']);

    $this->actingAs($user);

    Http::fake([
        'https://shop.test/robots.txt' => Http::response('', 404),
        'https://shop.test/p/1' => Http::response('slow down', 429),
    ]);

    probeShop('https://shop.test/p/1', $product)
        ->assertJsonPath('error.code', 'host_rate_limited')
        ->assertJsonPath('error.linkToken', null);
});

test('only the page that was refused can be kept, by the account and for the product it was refused for', function (): void {
    Http::fake([
        'https://shop.test/robots.txt' => Http::response('', 404),
        'https://shop.test/p/1' => Http::response('nope', 403),
    ]);
    $user = User::factory()->create();
    [$product, $other] = Product::factory()->for($user)->count(2)->create(['currency' => 'EUR']);
    $this->actingAs($user);
    $token = probeShop('https://shop.test/p/1', $product)->json('error.linkToken');
    $keep = fn (Product $for, mixed $token): TestResponse => $this->post(route('app.products.shops.keep-link', $for), ['token' => $token]);

    $keep($other, $token)->assertSessionHasErrors('draft');
    $keep($product, 'made up')->assertSessionHasErrors('draft');

    $this->actingAs(User::factory()->create());
    $keep($product, $token)->assertNotFound();

    $this->actingAs($user)->travel(61)->minutes();
    $keep($product, $token)->assertSessionHasErrors('draft');

    expect(Shop::query()->count())->toBe(0);
});

test('the product page shows a link as a link, not as a missing price', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['currency' => 'EUR']);
    keptLink($product, 'https://www.bol.com/nl/nl/p/thing/9200000000000001/');

    $this->actingAs($user);

    expect(shopRowOn(openProductPage($product->refresh()), 'bol.com'))
        // Without a price object the page prints "Link only".
        ->toHaveKey('price', null)
        ->toHaveKey('unitPrice.kind', 'note')
        ->and(data_get(shopRowOn(openProductPage($product), 'bol.com'), 'unitPrice.text'))->toContain('DipCatch cannot read this shop');
});

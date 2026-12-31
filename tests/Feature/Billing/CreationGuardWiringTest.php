<?php declare(strict_types=1);

use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The limits are only worth anything if every path that creates a product or
 * a shop actually calls the guard. These tests drive the real entry points
 * and assert that nothing reaches the database — they fail if a guard call
 * is deleted, which a test of `PlanLimits` on its own would not.
 */
/**
 * @return array<string, Closure|PromiseInterface>
 */
function guardWiringOffer(): array
{
    $json = json_encode([
        '@type' => 'Product',
        'name' => 'Demo Item',
        'offers' => [
            '@type' => 'Offer',
            'price' => '50.00',
            'priceCurrency' => 'EUR',
            'availability' => 'https://schema.org/InStock',
        ],
    ], JSON_THROW_ON_ERROR);

    return [
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/p/1' => Http::response(withJsonLd($json), 200, ['Content-Type' => 'text/html']),
    ];
}

beforeEach(function (): void {
    Cache::flush();
    RateLimiter::clear('dipcatch:fetcher:host:shop.example.com');
});

it('refuses the product over the limit on the URL-first flow', function (): void {
    Http::fake(guardWiringOffer());

    $user = User::factory()->create();
    Product::factory()->count(20)->create(['user_id' => $user->id]);
    $this->actingAs($user);

    $probe = probeShop('https://shop.example.com/p/1')->assertJsonPath('state', 'preview');
    trackProbedProduct($probe)->assertSessionHasErrors('limit');

    expect(session('errors')->first('limit'))->toContain('Your plan tracks up to 20 products.')
        ->and(Product::query()->where('user_id', $user->id)->count())->toBe(20)
        ->and(Shop::query()->count())->toBe(0);

    // The preview is still good once there is room.
    $user->products()->firstOrFail()->delete();
    trackProbedProduct($probe)->assertSessionHasNoErrors();
});

it('refuses the product over the limit on the manual flow', function (): void {
    $user = User::factory()->create();
    Product::factory()->count(20)->create(['user_id' => $user->id]);
    $this->actingAs($user);

    $this->post(route('app.products.store-manual'), ['title' => 'One too many', 'currency' => 'EUR'])->assertSessionHasErrors('limit');

    expect(session('errors')->first('limit'))->toContain('Your plan tracks up to 20 products.')
        ->and(Product::query()->where('user_id', $user->id)->count())->toBe(20);
});

it('refuses the fifth shop on a product', function (): void {
    Http::fake(guardWiringOffer());

    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'currency' => 'EUR']);
    Shop::factory()->count(4)->create(['product_id' => $product->id]);
    $this->actingAs($user);

    $probe = probeShop('https://shop.example.com/p/1', $product)->assertJsonPath('state', 'preview');
    addProbedShop($product, $probe)->assertSessionHasErrors('limit');

    expect(Shop::query()->where('product_id', $product->id)->count())->toBe(4);

    // The preview is still good once there is room.
    $product->shops()->firstOrFail()->delete();
    addProbedShop($product, $probe)->assertSessionHasNoErrors();

    expect(Shop::query()->where('product_id', $product->id)->count())->toBe(4);
});

it('lets a pro account past every one of those walls', function (): void {
    Http::fake(guardWiringOffer());

    $user = User::factory()->create();
    subscribeUser($user);
    $product = Product::factory()->create(['user_id' => $user->id, 'currency' => 'EUR']);
    Shop::factory()->count(4)->create(['product_id' => $product->id]);
    $this->actingAs($user);

    addProbedShop($product, probeShop('https://shop.example.com/p/1', $product));

    expect(Shop::query()->where('product_id', $product->id)->count())->toBe(5);
});

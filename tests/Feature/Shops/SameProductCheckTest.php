<?php declare(strict_types=1);

use App\Enums\ProductCategory;
use App\Http\Extension\ExtensionScope;
use App\Mcp\Servers\DipCatchServer;
use App\Mcp\Tools\AddShopTool;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Services\TypeSafe\TypeSafeClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Passport\Passport;

beforeEach(function (): void {
    config()->set('services.typesafe.key', 'test-key');
    config()->set('dipcatch.shop_checks.warn_below', 0.5);
    Cache::flush();
    RateLimiter::clear('dipcatch:fetcher:host:shop.example.com');
});

/**
 * A Pro account that switched the shop check on, with one tracked shop.
 */
function productWithShopChecks(bool $optedIn = true, bool $pro = true): Product
{
    $user = User::factory()->create(['shop_checks' => $optedIn]);

    if ($pro) {
        subscribeUser($user);
    }

    $product = Product::factory()->for($user)->create(['title' => 'Whiskas Adult Kip 12 x 85 g', 'currency' => 'EUR']);
    Shop::factory()->for($product)->create(['host' => 'zooplus.nl', 'pack_quantity' => 1020, 'pack_unit' => 'g', 'gtin' => '8711000530450']);

    return $product;
}

/**
 * @return array<string, mixed>
 */
function sameProductAnswer(float $chance): array
{
    return ['model' => 'jev-latest', 'answers' => ['draft' => ['type' => 'noul', 'noul' => $chance]], 'usage' => ['input_tokens' => 400, 'output_tokens' => 10]];
}

test('the add-shop preview warns when Jev doubts the page sells the same product', function (): void {
    Http::fake(fakeJsonLdOffer(name: 'Whiskas Adult Zalm 4 x 85 g') + [TypeSafeClient::ENDPOINT => Http::response(sameProductAnswer(0.12))]);
    $product = productWithShopChecks();
    $this->actingAs($product->user()->sole());

    probeShop('https://shop.example.com/p/1', $product)
        ->assertJsonPath('state', 'preview')
        ->assertJsonPath('preview.comparison.doubtsSameProduct', true)
        ->assertJsonPath('preview.comparison.matchPercent', null);

    Http::assertSent(function (Request $request): bool {
        if ($request->url() !== TypeSafeClient::ENDPOINT) {
            return false;
        }

        $question = $request->data()['questions']['draft'];

        // A pasted page is the shop the person chose; its country is no question.
        expect($request->data()['state']['tracked_pack_sizes'])->toBe(['1020 g'])
            ->and($request->data()['state'])->not->toHaveKey('shoppers_country')
            ->and($question['instructions']['question'])->not->toContain('shoppers in')
            ->and($question['type'])->toBe('noul')
            ->and($question['instructions']['candidate'])->toMatchArray(['shop' => 'shop.example.com', 'title' => 'Whiskas Adult Zalm 4 x 85 g']);

        return true;
    });
});

test('the preview stays quiet when Jev agrees, and confirming still works either way', function (): void {
    Http::fake(fakeJsonLdOffer(name: 'Whiskas Adult Kip 12 x 85 g') + [TypeSafeClient::ENDPOINT => Http::response(sameProductAnswer(0.93))]);
    $product = productWithShopChecks();
    $this->actingAs($product->user()->sole());

    $probe = probeShop('https://shop.example.com/p/1', $product)
        ->assertJsonPath('preview.comparison.doubtsSameProduct', false);
    addProbedShop($product, $probe)->assertSessionHasNoErrors();

    expect($product->shops()->count())->toBe(2);
});

test('nothing is sent without the opt-in, on the free plan, or for a product with no shop yet', function (string $case): void {
    Http::fake(fakeJsonLdOffer() + [TypeSafeClient::ENDPOINT => Http::response(sameProductAnswer(0.1))]);

    $product = match ($case) {
        'opted out' => productWithShopChecks(optedIn: false),
        'free plan' => productWithShopChecks(pro: false),
        'no shop yet' => tap(productWithShopChecks(), fn (Product $p) => $p->shops()->delete()),
        default => throw new InvalidArgumentException($case),
    };
    $this->actingAs($product->user()->sole());

    probeShop('https://shop.example.com/p/1', $product)
        ->assertJsonPath('state', 'preview')
        ->assertJsonPath('preview.comparison.doubtsSameProduct', false)
        ->assertJsonPath('preview.comparison.matchPercent', null);

    Http::assertNotSent(fn (Request $request): bool => $request->url() === TypeSafeClient::ENDPOINT);
})->with(['opted out', 'free plan', 'no shop yet']);

test('a shared barcode settles the check without a paid call', function (): void {
    $product = productWithShopChecks();
    $json = json_encode(['@type' => 'Product', 'name' => 'Whiskas multipack', 'gtin13' => '8711000530450', 'offers' => ['@type' => 'Offer', 'price' => '4.99', 'priceCurrency' => 'EUR', 'availability' => 'https://schema.org/InStock']], JSON_THROW_ON_ERROR);
    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/p/1' => Http::response(withJsonLd($json), 200, ['Content-Type' => 'text/html']),
        TypeSafeClient::ENDPOINT => Http::response(sameProductAnswer(0.1)),
    ]);
    $this->actingAs($product->user()->sole());

    probeShop('https://shop.example.com/p/1', $product)
        ->assertJsonPath('preview.comparison.doubtsSameProduct', false)
        ->assertJsonPath('preview.comparison.barcodeShop', 'shop.example.com')
        // No AI ran, so the preview does not credit one.
        ->assertJsonPath('preview.comparison.matchPercent', null);

    Http::assertNotSent(fn (Request $request): bool => $request->url() === TypeSafeClient::ENDPOINT);
});

test('a failed check logs a warning and leaves the preview unwarned', function (): void {
    Http::fake(fakeJsonLdOffer() + [TypeSafeClient::ENDPOINT => Http::response([], 500)]);
    Log::spy();
    $product = productWithShopChecks();
    $this->actingAs($product->user()->sole());

    probeShop('https://shop.example.com/p/1', $product)
        ->assertJsonPath('state', 'preview')
        ->assertJsonPath('preview.comparison.doubtsSameProduct', false)
        ->assertJsonPath('preview.comparison.matchPercent', null);

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'Same-product check failed'))->once();
});

test('a spent daily budget sends nothing', function (): void {
    config()->set('dipcatch.shop_checks.daily_limit_per_user', 1);
    Http::fake(fakeJsonLdOffer() + [TypeSafeClient::ENDPOINT => Http::response(sameProductAnswer(0.1))]);
    $product = productWithShopChecks();
    RateLimiter::increment('shop-check:add-shop:user:' . $product->user_id, 86400);
    $this->actingAs($product->user()->sole());

    probeShop('https://shop.example.com/p/1', $product)
        ->assertJsonPath('preview.comparison.doubtsSameProduct', false)
        ->assertJsonPath('preview.comparison.matchPercent', null);

    Http::assertNotSent(fn (Request $request): bool => $request->url() === TypeSafeClient::ENDPOINT);
});

test('the add_shop preview over MCP carries the doubt as a note', function (): void {
    Http::fake(fakeJsonLdOffer(url: 'https://shop.example.com/p/2', name: 'Whiskas Adult Zalm 4 x 85 g') + [TypeSafeClient::ENDPOINT => Http::response(sameProductAnswer(0.2))]);
    $product = productWithShopChecks();

    DipCatchServer::actingAs($product->user()->sole())
        ->tool(AddShopTool::class, ['product_id' => (string) $product->id, 'url' => 'https://shop.example.com/p/2'])
        ->assertOk()
        ->assertSee('An AI check doubts that this page sells the same product');
});

test('the pack size in the question counts the items on the web page only', function (string $client, string $packSize): void {
    Http::fake(fakeJsonLdOffer(name: 'Glasses 350 ml, 4 pcs') + [TypeSafeClient::ENDPOINT => Http::response(sameProductAnswer(0.9))]);
    $product = productWithShopChecks();
    $product->update(['category' => ProductCategory::Kitchen]);
    $user = $product->user()->sole();
    $url = 'https://shop.example.com/p/1';

    if ($client === 'web') {
        $this->actingAs($user);
        probeShop($url, $product)->assertJsonPath('state', 'preview');
    } elseif ($client === 'extension') {
        Passport::actingAs($user, [ExtensionScope::NAME]);
        $this->postJson("/api/extension/v1/products/{$product->id}/shops/preview", ['url' => $url])->assertOk();
    } else {
        DipCatchServer::actingAs($user)->tool(AddShopTool::class, ['product_id' => (string) $product->id, 'url' => $url])->assertOk();
    }

    Http::assertSent(fn (Request $request): bool => $request->url() === TypeSafeClient::ENDPOINT
        && data_get($request->data(), 'questions.draft.instructions.candidate.pack_size') === $packSize);
})->with([
    'web' => ['web', '1400 ml'],
    'extension' => ['extension', '350 ml'],
    'mcp' => ['mcp', '350 ml'],
]);

test('the add-shop preview offers the check to a Pro account that has it off', function (): void {
    Http::fake(fakeJsonLdOffer());
    $product = productWithShopChecks(optedIn: false);
    $this->actingAs($product->user()->sole());

    probeShop('https://shop.example.com/p/1', $product)
        ->assertJsonPath('preview.comparison.aiPrompt.place', 'add_shop');
});

test('the add-shop preview shows the AI check\'s match when it finds the same product', function (): void {
    Http::fake(fakeJsonLdOffer(name: 'Whiskas Adult Zalm 4 x 85 g') + [TypeSafeClient::ENDPOINT => Http::response(sameProductAnswer(0.93))]);
    $product = productWithShopChecks();
    $this->actingAs($product->user()->sole());

    probeShop('https://shop.example.com/p/1', $product)
        ->assertJsonPath('preview.comparison.matchPercent', 93)
        ->assertJsonPath('preview.comparison.doubtsSameProduct', false);
});

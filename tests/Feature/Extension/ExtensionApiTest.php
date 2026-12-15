<?php declare(strict_types=1);

use App\Http\Extension\ExtensionScope;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;

beforeEach(function (): void {
    Cache::flush();
    RateLimiter::clear('dipcatch:fetcher:host:shop.example.com');
    Http::preventStrayRequests();
});

function extensionUser(?User $user = null): User
{
    $user ??= User::factory()->create();
    Passport::actingAs($user, [ExtensionScope::NAME]);

    return $user;
}

test('a token without the extension scope is refused in the extension shape', function (): void {
    Passport::actingAs(User::factory()->create(), ['mcp:use']);

    $this->getJson('/api/extension/v1/me')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'missing_scope')
        ->assertJsonPath('error.actions', ['sign_in']);
});

test('an extension token cannot reach the MCP server', function (): void {
    extensionUser();

    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
        ->assertForbidden()
        ->assertJsonMissingPath('error.code');
});

test('a request without a token is unauthenticated', function (): void {
    $this->getJson('/api/extension/v1/me')
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');
});

test('an unverified account is told to verify its address', function (): void {
    extensionUser(User::factory()->unverified()->create());

    $this->getJson('/api/extension/v1/me')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'verify_email');
});

test('me reports the plan and how many products are left', function (): void {
    $me = extensionUser();
    Product::factory()->for($me)->create();

    $this->getJson('/api/extension/v1/me')
        ->assertOk()
        ->assertJsonPath('name', $me->name)
        ->assertJsonPath('product_count', 1)
        ->assertJsonPath('max_products', 20);
});

test('tracked lists only the users own shops on the normalised host', function (): void {
    $me = extensionUser();
    $mine = Product::factory()->for($me)->create(['title' => 'Mine']);
    Shop::factory()->for($mine)->create(['url' => 'https://shop.example.com/p/1?color=red']);
    Shop::factory()->for($mine)->create(['url' => 'https://other.example.com/p/2']);
    Shop::factory()->for(Product::factory()->create(['title' => 'Theirs']))->create(['url' => 'https://shop.example.com/p/9']);

    $this->getJson('/api/extension/v1/tracked?host=WWW.Shop.example.com')
        ->assertOk()
        ->assertJsonCount(1, 'pages')
        ->assertJsonPath('pages.0.product_title', 'Mine')
        ->assertJsonPath('pages.0.path', '/p/1')
        ->assertJsonPath('pages.0.query', 'color=red');
});

test('shops lists every host DipCatch reads, the same for every user', function (): void {
    extensionUser();

    $hosts = $this->getJson('/api/extension/v1/shops')
        ->assertOk()
        ->collect('hosts');

    expect($hosts->all())
        ->toContain('dirk.nl', 'ah.nl', 'amazon.de', 'zooplus.de')
        ->not->toContain('www.dirk.nl')
        ->toBe($hosts->unique()->values()->all());
});

test('shops gives the product path patterns the extension tests too, for shops whose pages carry no structured data', function (): void {
    extensionUser();

    $patterns = $this->getJson('/api/extension/v1/shops')->assertOk()->collect('product_paths');

    expect($patterns)->not->toHaveKey('dirk.nl')
        ->and($patterns->get('amazon.de'))->toBe($patterns->get('amazon.nl'));

    foreach (extensionProductPathCases() as $host => $case) {
        expect($patterns->get($host))->toBe($case['pattern']);

        foreach ($case['matches'] as $path) {
            expect(preg_match('~' . $case['pattern'] . '~', $path))->toBe(1, "{$host}{$path} should be a product page");
        }

        foreach ($case['misses'] as $path) {
            expect(preg_match('~' . $case['pattern'] . '~', $path))->toBe(0, "{$host}{$path} should not be a product page");
        }
    }
});

/**
 * The product-path cases that the extension's knownShops test runs through JavaScript too.
 *
 * @return array<string, array{pattern: string, matches: list<string>, misses: list<string>}>
 */
function extensionProductPathCases(): array
{
    $cases = [];

    foreach (File::json(base_path('tests/Fixtures/extension/product-paths.json')) as $host => $case) {
        if (! is_string($host) || ! is_array($case) || ! is_string($case['pattern'] ?? null) || ! is_array($case['matches'] ?? null) || ! is_array($case['misses'] ?? null)) {
            throw new UnexpectedValueException('A product-path case needs a pattern, matches and misses.');
        }

        $cases[$host] = [
            'pattern' => $case['pattern'],
            'matches' => array_values(array_filter($case['matches'], is_string(...))),
            'misses' => array_values(array_filter($case['misses'], is_string(...))),
        ];
    }

    return $cases;
}

test('previewing a new page returns the page, no match and a draft that creates the product', function (): void {
    Http::fake(fakeJsonLdOffer());
    $me = extensionUser();

    $draft = $this->postJson('/api/extension/v1/pages/preview', ['url' => 'https://shop.example.com/p/1'])
        ->assertOk()
        ->assertJsonPath('page.title', 'Demo Item')
        ->assertJsonPath('page.price', '50.00')
        ->assertJsonPath('match.kind', 'none')
        ->json('draft');

    $this->postJson('/api/extension/v1/products', ['draft' => $draft, 'title' => 'My item'])
        ->assertCreated()
        ->assertJsonPath('product.title', 'My item')
        ->assertJsonPath('product.shop_count', 1);

    expect($me->products()->count())->toBe(1);
});

test('a page already tracked answers before anything is fetched', function (): void {
    $me = extensionUser();
    $product = Product::factory()->for($me)->create(['title' => 'Airfryer']);
    Shop::factory()->for($product)->create(['url' => 'https://shop.example.com/p/1']);

    $this->postJson('/api/extension/v1/pages/preview', ['url' => 'https://www.shop.example.com/p/1/?utm_source=x'])
        ->assertOk()
        ->assertJsonPath('match.kind', 'tracked')
        ->assertJsonPath('match.products.0.title', 'Airfryer')
        ->assertJsonPath('draft', null);

    Http::assertNothingSent();
});

test('a page with the barcode of a tracked product is a strong match', function (): void {
    Http::fake(['https://shop.example.com/*' => Http::response(withJsonLd(json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        'name' => 'Demo Item',
        'gtin13' => '8711000123454',
        'offers' => ['@type' => 'Offer', 'price' => '50.00', 'priceCurrency' => 'EUR'],
    ], JSON_THROW_ON_ERROR)))]);
    $me = extensionUser();
    $product = Product::factory()->for($me)->create(['title' => 'Koffie', 'currency' => 'EUR']);
    Shop::factory()->for($product)->create(['url' => 'https://other.example.com/k', 'gtin' => '08711000123454']);

    $this->postJson('/api/extension/v1/pages/preview', ['url' => 'https://shop.example.com/p/1'])
        ->assertOk()
        ->assertJsonPath('match.kind', 'strong')
        ->assertJsonPath('match.products.0.id', (string) $product->id);
});

test('a page that cannot be read offers to keep it as a link', function (): void {
    Http::fake(['https://shop.example.com/*' => Http::response('<html><body>nothing</body></html>')]);
    extensionUser();

    $this->postJson('/api/extension/v1/pages/preview', ['url' => 'https://shop.example.com/p/1'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'page_unreadable')
        ->assertJsonPath('error.actions', ['keep_as_link', 'try_again']);
});

test('a page the extension cannot track is answered without an error report', function (string $url, string $code): void {
    Exceptions::fake();
    Http::fake(['https://shop.example.com/*' => Http::response('<html><body>nothing</body></html>')]);
    extensionUser();

    $this->postJson('/api/extension/v1/pages/preview', ['url' => $url])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', $code);

    Exceptions::assertNothingReported();
})->with([
    'a comparison site' => ['https://tweakers.net/pricewatch/1234567/lamp.html', 'not_a_shop'],
    'a page without a price' => ['https://shop.example.com/p/1', 'page_unreadable'],
]);

test('a missing url is invalid input in the extension shape', function (): void {
    extensionUser();

    $this->postJson('/api/extension/v1/pages/preview', [])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid_input')
        ->assertJsonStructure(['error' => ['details' => ['fields' => ['url']]]]);
});

test('adding a shop previews for the product, then confirms with the draft', function (): void {
    Http::fake(fakeJsonLdOffer());
    $me = extensionUser();
    $product = Product::factory()->for($me)->create(['currency' => 'EUR']);

    $draft = $this->postJson("/api/extension/v1/products/{$product->id}/shops/preview", ['url' => 'https://shop.example.com/p/1'])
        ->assertOk()
        ->assertJsonPath('product.id', (string) $product->id)
        ->assertJsonPath('notes.doubts_same_product', false)
        ->json('draft');

    $this->postJson("/api/extension/v1/products/{$product->id}/shops", ['draft' => $draft])
        ->assertCreated()
        ->assertJsonPath('product.shop_count', 1);

    $this->postJson("/api/extension/v1/products/{$product->id}/shops", ['draft' => $draft])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'draft_spent')
        ->assertJsonPath('error.actions', ['preview_again']);
});

test('another users product answers as one that does not exist', function (): void {
    extensionUser();
    $theirs = Product::factory()->create();

    $this->postJson("/api/extension/v1/products/{$theirs->id}/shops/preview", ['url' => 'https://shop.example.com/p/1'])
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');

    $this->postJson("/api/extension/v1/products/{$theirs->id}/shops", ['draft' => 'anything'])
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');

    $this->postJson("/api/extension/v1/products/{$theirs->id}/shops", ['keep_as_link' => true, 'url' => 'https://shop.example.com/p/1'])
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');

    Http::assertNothingSent();
    expect($theirs->shops()->count())->toBe(0);
});

test('a page already on the product is a duplicate', function (): void {
    $me = extensionUser();
    $product = Product::factory()->for($me)->create();
    Shop::factory()->for($product)->create(['url' => 'https://shop.example.com/p/1']);

    $this->postJson("/api/extension/v1/products/{$product->id}/shops", ['keep_as_link' => true, 'url' => 'https://shop.example.com/p/1'])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'duplicate');
});

test('keeping an unreadable page as a link adds it to the product', function (): void {
    $me = extensionUser();
    $product = Product::factory()->for($me)->create();

    $this->postJson("/api/extension/v1/products/{$product->id}/shops", ['keep_as_link' => true, 'url' => 'https://shop.example.com/p/1'])
        ->assertCreated();

    expect($product->shops()->sole()->isReference())->toBeTrue();
});

test('a new product over the plan limit is refused with an upgrade action', function (): void {
    Http::fake(fakeJsonLdOffer());
    Config::set('plans.free.max_products', 0);
    extensionUser();

    $draft = $this->postJson('/api/extension/v1/pages/preview', ['url' => 'https://shop.example.com/p/1'])->json('draft');

    $this->postJson('/api/extension/v1/products', ['draft' => $draft])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'plan_limit')
        ->assertJsonPath('error.actions', ['upgrade']);
});

test('the extension api is rate limited per user', function (): void {
    extensionUser();

    for ($i = 0; $i < 60; $i++) {
        $this->getJson('/api/extension/v1/me')->assertOk();
    }

    $this->getJson('/api/extension/v1/me')
        ->assertTooManyRequests()
        ->assertJsonPath('error.code', 'rate_limited')
        ->assertHeader('Retry-After');
});

test('mcp errors keep their own shape', function (): void {
    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
        ->assertUnauthorized()
        ->assertJsonMissingPath('error.code');
});

test('signing out revokes the token the extension used, and its refresh token', function (): void {
    $user = extensionUser();
    $client = Client::factory()->create();
    $token = Token::query()->forceCreate([
        'id' => 'token-1',
        'user_id' => $user->id,
        'client_id' => $client->getKey(),
        'scopes' => [ExtensionScope::NAME],
        'revoked' => false,
        'expires_at' => now()->addHour(),
    ]);
    $refresh = RefreshToken::query()->forceCreate([
        'id' => 'refresh-1',
        'access_token_id' => 'token-1',
        'revoked' => false,
        'expires_at' => now()->addMonth(),
    ]);
    $user->withAccessToken(new AccessToken(['oauth_access_token_id' => 'token-1', 'oauth_scopes' => [ExtensionScope::NAME]]));

    $this->deleteJson('/api/extension/v1/token')->assertNoContent();

    expect($token->fresh()?->revoked)->toBeTrue()
        ->and($refresh->fresh()?->revoked)->toBeTrue();
});

test('signing out leaves the users other tokens unrevoked', function (): void {
    $user = extensionUser();
    $client = Client::factory()->create();

    foreach (['token-1', 'token-2'] as $id) {
        Token::query()->forceCreate([
            'id' => $id,
            'user_id' => $user->id,
            'client_id' => $client->getKey(),
            'scopes' => [ExtensionScope::NAME],
            'revoked' => false,
            'expires_at' => now()->addHour(),
        ]);
    }
    $user->withAccessToken(new AccessToken(['oauth_access_token_id' => 'token-1', 'oauth_scopes' => [ExtensionScope::NAME]]));

    $this->deleteJson('/api/extension/v1/token')->assertNoContent();

    expect(Token::query()->findOrFail('token-1')->revoked)->toBeTrue()
        ->and(Token::query()->findOrFail('token-2')->revoked)->toBeFalse();
});

test('a page selling several variants asks the user to choose one', function (): void {
    $url = 'https://www.prometeus.nl/products/fit-co-protein-bar-10-x-55-g';
    Http::fake([
        'https://www.prometeus.nl/robots.txt' => Http::response('', 404),
        $url => Http::response((string) file_get_contents(base_path('tests/Fixtures/scraper/shopify_prometeus_variants.html')), 200, ['Content-Type' => 'text/html']),
    ]);
    extensionUser();

    $response = $this->postJson('/api/extension/v1/pages/preview', ['url' => $url])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'choose_variant')
        ->assertJsonPath('error.actions', ['choose_variant']);

    expect($response->json('error.details.variants.0'))->toHaveKeys(['key', 'title', 'price']);
});

test('a new-product draft confirmed onto a product is invalid and writes no shop', function (): void {
    Http::fake(fakeJsonLdOffer());
    $me = extensionUser();
    $product = Product::factory()->for($me)->create(['currency' => 'EUR']);

    $draft = $this->postJson('/api/extension/v1/pages/preview', ['url' => 'https://shop.example.com/p/1'])
        ->assertOk()
        ->json('draft');

    $this->postJson("/api/extension/v1/products/{$product->id}/shops", ['draft' => $draft])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'draft_invalid')
        ->assertJsonPath('error.actions', ['preview_again']);

    expect($product->shops()->count())->toBe(0);
});

test('a shop draft older than fifteen minutes is expired and writes no shop', function (): void {
    Http::fake(fakeJsonLdOffer());
    $me = extensionUser();
    $product = Product::factory()->for($me)->create(['currency' => 'EUR']);

    $draft = $this->postJson("/api/extension/v1/products/{$product->id}/shops/preview", ['url' => 'https://shop.example.com/p/1'])
        ->assertOk()
        ->json('draft');

    $this->travel(16)->minutes();

    $this->postJson("/api/extension/v1/products/{$product->id}/shops", ['draft' => $draft])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'draft_expired')
        ->assertJsonPath('error.actions', ['preview_again']);

    expect($product->shops()->count())->toBe(0);
});

test('keeping a link on a product at the shop limit is refused with an upgrade action', function (): void {
    Config::set('plans.free.max_shops_per_product', 1);
    $me = extensionUser();
    $product = Product::factory()->for($me)->create();
    Shop::factory()->for($product)->create();

    $this->postJson("/api/extension/v1/products/{$product->id}/shops", ['keep_as_link' => true, 'url' => 'https://shop.example.com/p/1'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'plan_limit')
        ->assertJsonPath('error.actions', ['upgrade']);

    expect($product->shops()->count())->toBe(1);
});

test('a page tracked on two products as different variants lists both before anything is fetched', function (): void {
    $me = extensionUser();
    $red = Product::factory()->for($me)->create(['title' => 'Kettle red']);
    $blue = Product::factory()->for($me)->create(['title' => 'Kettle blue']);
    Shop::factory()->for($red)->create(['url' => 'https://shop.example.com/p/1', 'variant_key' => 'red']);
    Shop::factory()->for($blue)->create(['url' => 'https://shop.example.com/p/1', 'variant_key' => 'blue']);

    $this->postJson('/api/extension/v1/pages/preview', ['url' => 'https://shop.example.com/p/1'])
        ->assertOk()
        ->assertJsonPath('match.kind', 'tracked')
        ->assertJsonCount(2, 'match.products')
        ->assertJsonPath('draft', null);

    Http::assertNothingSent();
});

test('a store request that mixes or misses the keep-as-link fields is invalid input', function (array $payload): void {
    $me = extensionUser();
    $product = Product::factory()->for($me)->create();

    $this->postJson("/api/extension/v1/products/{$product->id}/shops", $payload)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid_input');

    expect($product->shops()->count())->toBe(0);
})->with([
    'a draft with keep_as_link' => [['keep_as_link' => true, 'url' => 'https://shop.example.com/p/1', 'draft' => 'anything']],
    'keep_as_link without a url' => [['keep_as_link' => true]],
]);

test('keeping a link that is not a url is refused and writes no shop', function (): void {
    $me = extensionUser();
    $product = Product::factory()->for($me)->create();

    $this->postJson("/api/extension/v1/products/{$product->id}/shops", ['keep_as_link' => true, 'url' => 'not a url'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid_url');

    expect($product->shops()->count())->toBe(0);
});

test('tracked answers an empty list for a host that is not valid', function (string $host): void {
    extensionUser();

    $this->getJson('/api/extension/v1/tracked?host=' . rawurlencode($host))
        ->assertOk()
        ->assertExactJson(['pages' => []]);
})->with(['a host with a space' => 'exa mple', 'only the root dot' => '.']);

test('a currency mismatch does not offer to keep the page as a link', function (): void {
    Http::fake(fakeJsonLdOffer(currency: 'USD'));
    $me = extensionUser();
    $product = Product::factory()->for($me)->create(['currency' => 'EUR']);

    $this->postJson("/api/extension/v1/products/{$product->id}/shops/preview", ['url' => 'https://shop.example.com/p/1'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'currency_mismatch')
        ->assertJsonPath('error.actions', []);
});

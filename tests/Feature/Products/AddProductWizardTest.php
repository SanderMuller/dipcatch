<?php declare(strict_types=1);

use App\Actions\Shops\ProbeBudget;
use App\Actions\Shops\ProbeShopUrl;
use App\Http\Extension\ExtensionScope;
use App\Models\PriceCheck;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Services\ShopFetcher\HostFetchMemory;
use App\Services\ShopFetcher\ShopFetcher;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Laravel\Passport\Client;
use Laravel\Passport\Token;

function fakeCreateFlowOffer(string $url = 'https://shop.example.com/p/1', string $price = '50.00', string $currency = 'EUR', string $title = 'Demo Item'): array
{
    $host = parse_url($url, PHP_URL_HOST) ?: 'shop.example.com';
    $json = json_encode([
        '@type' => 'Product',
        'name' => $title,
        'image' => 'https://shop.example.com/img.jpg',
        'offers' => [
            '@type' => 'Offer',
            'price' => $price,
            'priceCurrency' => $currency,
            'availability' => 'https://schema.org/InStock',
        ],
    ], JSON_THROW_ON_ERROR);

    return [
        "https://{$host}/robots.txt" => Http::response('', 404),
        $url => Http::response(withJsonLd($json), 200, ['Content-Type' => 'text/html']),
    ];
}

beforeEach(function (): void {
    Cache::flush();
    RateLimiter::clear('dipcatch:fetcher:host:shop.example.com');
});

function signInToWizard(): User
{
    $user = User::factory()->create();
    test()->actingAs($user);

    return $user;
}

test('the preview brings a title and an image to start the fields with', function (): void {
    Http::fake(fakeCreateFlowOffer());
    signInToWizard();

    probeShop('https://shop.example.com/p/1')
        ->assertOk()
        ->assertJsonPath('state', 'preview')
        ->assertJsonPath('preview.title', 'Demo Item')
        ->assertJsonPath('preview.imageUrl', 'https://shop.example.com/img.jpg')
        ->assertJsonPath('preview.existingProduct', null);
});

test('the preview shows the photo and links to the page it reads', function (): void {
    Http::fake(fakeCreateFlowOffer());
    signInToWizard();

    probeShop('https://shop.example.com/p/1')
        ->assertJsonPath('preview.page.href', 'https://shop.example.com/p/1')
        ->assertJsonPath('preview.page.rel', 'noopener noreferrer')
        ->assertJsonPath('preview.page.name', 'shop.example.com')
        ->assertJsonPath('preview.images', ['https://shop.example.com/img.jpg']);
});

test('the prefilled title has the shop name and buying word taken off', function (): void {
    // Cleaning lives in the draft, so the web preview gets it as well as the
    // MCP tools. What the page calls itself is written for search engines.
    // "Example" is the shop's name in shop.example.com, and "kopen" the
    // buying word behind it.
    Http::fake(fakeCreateFlowOffer(title: 'Demo Item - 12 x 55 g kopen | Example'));
    signInToWizard();

    probeShop('https://shop.example.com/p/1')->assertJsonPath('preview.title', 'Demo Item - 12 x 55 g');
});

test('confirm creates product + shop + initial price check and recomputes cheapest', function (): void {
    Http::fake(fakeCreateFlowOffer());
    $user = signInToWizard();

    $response = trackProbedProduct(probeShop('https://shop.example.com/p/1'), ['title' => ' My Tracked Item '])->assertSessionHasNoErrors();

    $product = Product::query()->where('user_id', $user->id)->sole();
    $response->assertRedirect(route('app.products.create', ['product' => $product->id, 'step' => 2]));

    expect($product->title)->toBe('My Tracked Item')
        ->and($product->image_url)->toBe('https://shop.example.com/img.jpg')
        ->and($product->currency)->toBe('EUR')
        // No alert yet: the drop check uses the default.
        ->and($product->drop_threshold_pct)->toBeNull()
        ->and($product->drop_threshold_abs)->toBeNull()
        ->and($product->active)->toBeTrue();

    $shop = Shop::query()->where('product_id', $product->id)->sole();
    expect($shop->url)->toBe('https://shop.example.com/p/1')
        ->and((string) $shop->current_price)->toBe('50.00')
        ->and(PriceCheck::query()->where('shop_id', $shop->id)->count())->toBe(1)
        ->and($product->cheapest_shop_id)->toBe($shop->id)
        ->and((string) $product->cheapest_price)->toBe('50.00');
});

test('an edited image is what gets stored', function (): void {
    Http::fake(fakeCreateFlowOffer());
    signInToWizard();

    trackProbedProduct(probeShop('https://shop.example.com/p/1'), ['image_url' => 'https://example.test/own.jpg'])->assertSessionHasNoErrors();

    expect(Product::query()->sole()->image_url)->toBe('https://example.test/own.jpg');
});

test('a field that is refused blocks confirm, persists nothing and leaves the preview usable', function (string $field, string $refused): void {
    Http::fake(fakeCreateFlowOffer());
    signInToWizard();
    $probe = probeShop('https://shop.example.com/p/1');

    trackProbedProduct($probe, [$field => $refused])->assertSessionHasErrors($field);
    expect(Product::query()->count())->toBe(0);

    trackProbedProduct($probe)->assertSessionHasNoErrors();
    expect(Product::query()->count())->toBe(1);
})->with([
    'an empty title' => ['title', ''],
    'an image url whose scheme is not http(s)' => ['image_url', 'ftp://shop.example.com/img.jpg'],
]);

test('URL already tracked on another product of this user shows a warning but confirm still works', function (): void {
    Http::fake(fakeCreateFlowOffer());
    $user = signInToWizard();
    $existingProduct = Product::factory()->for($user)->create(['title' => 'Existing Tracker']);
    Shop::factory()->for($existingProduct)->create(['url' => 'https://shop.example.com/p/1']);

    $probe = probeShop('https://shop.example.com/p/1')
        ->assertJsonPath('state', 'preview')
        ->assertJsonPath('preview.existingProduct', ['id' => $existingProduct->id, 'title' => 'Existing Tracker']);

    trackProbedProduct($probe)->assertSessionHasNoErrors();

    expect(Product::query()->where('user_id', $user->id)->count())->toBe(2);
});

test('URL tracked only by another user shows no warning', function (): void {
    Http::fake(fakeCreateFlowOffer());
    Shop::factory()->for(Product::factory())->create(['url' => 'https://shop.example.com/p/1']);
    signInToWizard();

    probeShop('https://shop.example.com/p/1')
        ->assertJsonPath('state', 'preview')
        ->assertJsonPath('preview.existingProduct', null);
});

test('fetch-level failure shows the error state', function (): void {
    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/p/1' => Http::response('Server error', 500),
    ]);
    signInToWizard();

    probeShop('https://shop.example.com/p/1')
        ->assertJsonPath('state', 'error')
        ->assertJsonPath('error.code', 'temporary_failure')
        // The status reaches the sentence.
        ->assertJsonPath('error.message', 'The shop is having a server problem (HTTP 500). Try again later.');
});

test('an unservable shop explains itself instead of printing the raw error code', function (): void {
    Http::fake(); // any HTTP call would be an unexpected fetch — the check is host-based, before any fetch.
    signInToWizard();

    $message = probeShop('https://www.plus.nl/product/fanta-orange-fles-1500-ml-991700')
        ->assertJsonPath('state', 'error')
        ->assertJsonPath('error.code', 'shop_not_servable')
        ->json('error.message');

    expect($message)->toContain('builds its prices in the browser')->not->toContain('shop_not_servable');
    Http::assertNothingSent();
});

test('extraction failure flips to manual selector and selectors create the product', function (): void {
    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/p/1' => Http::response(
            '<html><head><title>Widget</title></head><body><span id="p">19.95</span></body></html>',
            200,
            ['Content-Type' => 'text/html'],
        ),
    ]);
    $user = signInToWizard();

    probeShop('https://shop.example.com/p/1')->assertJsonPath('state', 'manual_selector');
    $probe = probeShop('https://shop.example.com/p/1', input: ['selectors' => ['price' => '#p'], 'currency' => 'EUR'])
        ->assertJsonPath('state', 'preview');
    trackProbedProduct($probe, ['title' => 'Selector Item'])->assertSessionHasNoErrors();

    $product = Product::query()->where('user_id', $user->id)->sole();
    expect($product->title)->toBe('Selector Item')->and($product->currency)->toBe('EUR');

    $shop = Shop::query()->where('product_id', $product->id)->sole();
    expect($shop->adapter_key)->toBe('user-selector')->and($shop->price_selector)->toBe('#p');
});

test('abandoning after probe persists nothing', function (): void {
    Http::fake(fakeCreateFlowOffer());
    signInToWizard();

    probeShop('https://shop.example.com/p/1')->assertJsonPath('state', 'preview');

    expect(Product::query()->count())->toBe(0)->and(Shop::query()->count())->toBe(0);
});

test('create page renders the wizard, and the old manual page sends you to its by-hand mode', function (): void {
    signInToWizard();

    $page = $this->get('/app/products/create')->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('products/create'));
    expect($page->inertiaProps('title'))->toBe('Track a product')
        ->and($page->inertiaProps('mode'))->toBe('url')
        ->and($page->inertiaProps('step'))->toBe(1);

    $this->get('/app/products/create-manual?idea=coffee')
        ->assertRedirect(route('app.products.create', ['mode' => 'manual', 'idea' => 'coffee']));
});

test('the address opens step 1 on the form it names', function (mixed $mode, string $opens): void {
    signInToWizard();

    expect($this->get(route('app.products.create', ['mode' => $mode]))->assertOk()->inertiaProps('mode'))->toBe($opens);
})->with([
    'by hand' => ['manual', 'manual'],
    'a mode that does not exist' => ['other', 'url'],
    'not a string' => [['manual'], 'url'],
]);

test('extraction failure offers a shop request', function (): void {
    config()->set('site.contact_email', 'hello@example.test');

    $json = json_encode(['@context' => 'https://schema.org', '@type' => 'Product', 'name' => 'No-Offer Product'], JSON_THROW_ON_ERROR);
    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/p/1' => Http::response(withJsonLd($json), 200, ['Content-Type' => 'text/html']),
    ]);
    signInToWizard();

    probeShop('https://shop.example.com/p/1')
        ->assertJsonPath('state', 'error')
        ->assertJsonPath('error.code', 'extraction_failed')
        ->assertJsonPath('error.offersRequest', true)
        // There is no product to keep the link on.
        ->assertJsonPath('error.linkToken', null);
});

/**
 * Each of these messages pulls a number out of the probe's context — a
 * failure count, a retry delay, an HTTP status — and falls back to a
 * plausible-looking default when the key is absent. A key that stopped
 * arriving would still read fine and tell the shopper something untrue, so
 * these drive the real failure.
 */
test('a blocking shop names Cloudflare on the first refusal', function (): void {
    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/p/1' => Http::response('Forbidden', 403),
    ]);
    signInToWizard();

    expect(probeShop('https://shop.example.com/p/1')->assertJsonPath('error.code', 'blocked')->json('error.message'))
        ->toContain('This shop is blocking automated checks (Cloudflare/Akamai).')
        ->not->toContain('blocked our last');
});

test('a persistently blocking shop counts the refusals instead', function (): void {
    // PERSISTENT_AFTER is 3, and this probe adds the fourth.
    for ($i = 1; $i <= 3; $i++) {
        app(HostFetchMemory::class)->record('shop.example.com', HostFetchMemory::KIND_BLOCKED);
    }

    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/p/1' => Http::response('Forbidden', 403),
    ]);
    signInToWizard();

    expect(probeShop('https://shop.example.com/p/1')->assertJsonPath('error.code', 'blocked')->json('error.message'))
        ->toContain('This shop has blocked our last 4 requests.')
        ->not->toContain('Cloudflare');
});

test('a shop that has gone quiet for a while counts the silences', function (): void {
    for ($i = 1; $i <= 3; $i++) {
        app(HostFetchMemory::class)->record('shop.example.com', HostFetchMemory::KIND_SILENT);
    }

    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/p/1' => Http::response('Server error', 500),
    ]);
    signInToWizard();

    expect(probeShop('https://shop.example.com/p/1')->assertJsonPath('error.code', 'temporary_failure')->json('error.message'))
        ->toContain('answered our last 4 requests')
        ->not->toContain('server problem');
});

test('a 429 from the shop states the wait it asked for', function (): void {
    Http::fake([
        'https://shop.example.com/robots.txt' => Http::response('', 404),
        'https://shop.example.com/p/1' => Http::response('Slow down', 429, ['Retry-After' => '90']),
    ]);
    signInToWizard();

    probeShop('https://shop.example.com/p/1')
        ->assertJsonPath('error.code', 'host_rate_limited')
        ->assertJsonPath('error.message', 'This shop returned a rate-limit response (HTTP 429). Try again in 90 seconds.');
});

test('our own per-host throttle says so rather than blaming the shop', function (): void {
    // Spend the host bucket, so the fetch never leaves the building.
    $limit = config()->integer('dipcatch.fetcher.rate_limit_per_minute');
    for ($i = 1; $i <= $limit; $i++) {
        RateLimiter::increment(ShopFetcher::throttleKey('shop.example.com'));
    }

    Http::fake();
    signInToWizard();

    expect(probeShop('https://shop.example.com/p/1')->assertJsonPath('error.code', 'local_throttle')->json('error.message'))
        ->toContain('spacing out checks to this shop to be polite')
        // A real delay, not the '~60' fallback. The exact number depends on
        // where in the window the bucket was spent, so the tilde is what
        // separates "a value arrived" from "the key did not".
        ->not->toContain('~60');

    // Robots is consulted before the throttle, so a robots request does go
    // out. The page itself must not.
    Http::assertNotSent(fn (Request $request): bool => $request->url() === 'https://shop.example.com/p/1');
});

test('too many probes in a minute states the wait', function (): void {
    Http::fake(fakeCreateFlowOffer());
    $user = signInToWizard();

    foreach (range(1, ProbeBudget::PER_MINUTE) as $i) {
        app(ProbeShopUrl::class)(null, "https://shop.example.com/p/{$i}", $user);
    }

    expect(probeShop('https://shop.example.com/p/over')->assertJsonPath('error.code', 'probe_rate_limited')->json('error.message'))
        ->toContain('You have checked too many links in the last minute.')
        ->not->toContain('~60');
});

function connectAssistantFor(User $user, bool $revoked = false): void
{
    $client = new Client();
    $client->id = (string) Str::uuid();
    $client->name = 'Claude';
    $client->redirect_uris = ['https://example.test/callback'];
    $client->grant_types = ['authorization_code'];
    $client->revoked = false;
    $client->save();

    Token::query()->forceCreate([
        'id' => (string) Str::uuid(),
        'user_id' => $user->getKey(),
        'client_id' => $client->getKey(),
        'scopes' => ['mcp:use'],
        'revoked' => $revoked,
        'expires_at' => now()->addDay(),
    ]);
}

test('the page offers Claude as another way to add products and shops, until an assistant is connected', function (): void {
    $user = signInToWizard();

    expect($this->get(route('app.products.create'))->inertiaProps('assistant'))->toBeNull();

    connectAssistantFor($user);

    expect($this->get(route('app.products.create'))->inertiaProps('assistant'))->toBe('Claude');
});

test('a grant that no longer works does not count as connected', function (Closure $break): void {
    $user = signInToWizard();
    connectAssistantFor($user);
    $break();

    expect($this->get(route('app.products.create'))->inertiaProps('assistant'))->toBeNull();
})->with([
    'a disconnected one' => [fn () => Token::query()->update(['revoked' => true])],
    'one without the DipCatch tools scope' => [fn () => Token::query()->update(['scopes' => json_encode(['profile'])])],
    'an expired one' => [fn () => Token::query()->update(['expires_at' => now()->subMinute()])],
    'one from a revoked client' => [fn () => Client::query()->update(['revoked' => true])],
]);

test('the hint names the assistant that is connected', function (): void {
    connectAssistantFor(signInToWizard());
    Client::query()->update(['name' => 'ChatGPT']);

    expect($this->get(route('app.products.create'))->inertiaProps('assistant'))->toBe('ChatGPT');
});

test('the extension offer leaves once the person is signed in to the extension, and returns after they sign out', function (): void {
    connectAssistantFor(signInToWizard());

    expect($this->get(route('app.products.create'))->inertiaProps('extensionUrl'))->toBe(route('extension.chrome'));

    Token::query()->update(['scopes' => json_encode([ExtensionScope::NAME])]);
    expect($this->get(route('app.products.create'))->inertiaProps('extensionUrl'))->toBeNull();

    Token::query()->update(['revoked' => true]);
    expect($this->get(route('app.products.create'))->inertiaProps('extensionUrl'))->toBe(route('extension.chrome'));
});

test('the preview leads with the price per unit when the page states a pack size', function (): void {
    Http::fake(fakeCreateFlowOffer(price: '1.99', title: 'Chips naturel 370 g'));
    signInToWizard();

    probeShop('https://shop.example.com/p/1')
        ->assertJsonPath('preview.unitPrice', '€5.38 /kg')
        ->assertJsonPath('preview.packLine', '€1.99 for 370 g');
});

test('the preview leads with the pack price when the page states no size', function (): void {
    Http::fake(fakeCreateFlowOffer(price: '299.00', title: 'Camera'));
    signInToWizard();

    probeShop('https://shop.example.com/p/1')
        ->assertJsonPath('preview.price', '€299.00')
        ->assertJsonPath('preview.unitPrice', null)
        ->assertJsonPath('preview.packLine', null);
});

describe('step 1 by hand', function (): void {
    it('creates a product the scraper cannot read, and moves on to the shops', function (): void {
        $user = signInToWizard();

        $response = $this->post(route('app.products.store-manual'), ['title' => 'Local roastery beans', 'image_url' => 'https://example.test/beans.jpg', 'currency' => 'EUR'])
            ->assertSessionHasNoErrors();

        $product = Product::query()->where('user_id', $user->id)->sole();
        $response->assertRedirect(route('app.products.create', ['product' => $product->id, 'step' => 2]));

        expect($product->title)->toBe('Local roastery beans')
            ->and($product->image_url)->toBe('https://example.test/beans.jpg')
            ->and($product->active)->toBeTrue()
            // No alert input yet: the default rule applies.
            ->and($product->drop_threshold_pct)->toBeNull();
    });

    it('accepts a currency typed in lower case', function (): void {
        signInToWizard();

        $this->post(route('app.products.store-manual'), ['title' => 'Local roastery beans', 'image_url' => '', 'currency' => 'eur'])->assertSessionHasNoErrors();

        expect(Product::query()->sole()->currency)->toBe('EUR');
    });

    it('refuses what it cannot store', function (array $changed, string $field): void {
        signInToWizard();

        $this->post(route('app.products.store-manual'), ['title' => 'Local roastery beans', 'image_url' => '', 'currency' => 'EUR', ...$changed])->assertSessionHasErrors($field);

        expect(Product::query()->count())->toBe(0);
    })->with([
        'no title' => [['title' => ' '], 'title'],
        'a currency that is not an ISO 4217 code' => [['currency' => 'ZZZ'], 'currency'],
        'an image url whose scheme is not http(s)' => [['image_url' => 'ftp://example.test/beans.jpg'], 'image_url'],
    ]);
});

describe('the steps', function (): void {
    it('resumes on the step and product in the URL', function (): void {
        $product = Product::factory()->for(signInToWizard())->create(['title' => 'Coffee beans']);

        $page = wizardStep($product, 3);

        expect($page->inertiaProps('step'))->toBe(3)
            ->and($page->inertiaProps('product.title'))->toBe('Coffee beans')
            ->and($page->inertiaProps('alert'))->toBeArray();
    });

    it('starts on step 1 when there is no product yet', function (): void {
        signInToWizard();

        $page = $this->get(route('app.products.create', ['step' => 3]));

        expect($page->inertiaProps('step'))->toBe(1)->and($page->inertiaProps('product'))->toBeNull();
    });

    it('clamps a step out of range', function (mixed $step, int $opens): void {
        $product = Product::factory()->for(signInToWizard())->create();

        expect($this->get(route('app.products.create', ['product' => $product->id, 'step' => $step]))->assertOk()->inertiaProps('step'))->toBe($opens);
    })->with([[9, 3], [0, 1], [-2, 1], ['two', 1], [['2'], 1]]);

    it('answers 404 for a product that is not this account\'s to finish', function (string $id): void {
        $other = Product::factory()->create();
        signInToWizard();

        $this->get(route('app.products.create', ['product' => $id === 'foreign' ? $other->id : $id, 'step' => 2]))->assertNotFound();
    })->with([
        'another account\'s product' => ['foreign'],
        'a malformed id' => ['not-a-uuid'],
        'an unknown id' => ['01929a8e-0000-7000-8000-000000000000'],
    ]);

    it('saves nothing on a product of another account', function (): void {
        $other = Product::factory()->create(['title' => 'Theirs']);
        signInToWizard();

        $this->patch(route('app.products.details.update', $other), ['title' => 'Mine', 'image_url' => '', 'step' => 2])->assertNotFound();
        $this->put(route('app.products.alert.update', $other), ['alert_state' => 'x', 'alert_helper' => 'price'])->assertNotFound();
        $this->post(route('app.products.discovery.store', $other))->assertNotFound();
        $this->postJson(route('app.products.alert-suggestion', $other))->assertNotFound();

        expect($other->refresh()->title)->toBe('Theirs');
    });

    it('keeps the name and photo editable after the save, with the edit page\'s side effects', function (): void {
        $product = Product::factory()->for(signInToWizard())->create(['title' => 'Old name', 'tracking_idea' => 'coffee_tea']);
        Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1'])
            ->forceFill(['image_url' => 'https://ah.nl/img.jpg'])->save();

        expect(wizardStep($product, 1)->inertiaProps('shopImages.0.url'))->toBe('https://ah.nl/img.jpg');

        $this->patch(route('app.products.details.update', $product), ['title' => 'New name', 'image_url' => 'https://ah.nl/img.jpg', 'step' => 2])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('app.products.create', ['product' => $product->id, 'step' => 2]));

        $product->refresh();

        expect($product->title)->toBe('New name')
            ->and($product->image_url)->toBe('https://ah.nl/img.jpg')
            // Jev read the old name; the idea it picked from it goes.
            ->and($product->tracking_idea)->toBeNull();
    });

    it('leaves step 1 by the step list as well, to the step that was asked for', function (): void {
        $product = Product::factory()->for(signInToWizard())->create(['title' => 'Old name']);

        $this->patch(route('app.products.details.update', $product), ['title' => 'New name', 'image_url' => '', 'step' => 3])
            ->assertRedirect(route('app.products.create', ['product' => $product->id, 'step' => 3]));

        expect($product->refresh()->title)->toBe('New name');
    });

    it('stays on step 1 when the name it would save is empty', function (): void {
        $product = Product::factory()->for(signInToWizard())->create(['title' => 'Kept']);
        $stepOne = route('app.products.create', ['product' => $product->id, 'step' => 1]);

        $this->from($stepOne)
            ->patch(route('app.products.details.update', $product), ['title' => '', 'image_url' => '', 'step' => 2])
            ->assertSessionHasErrors('title')
            ->assertRedirect($stepOne);

        expect($product->refresh()->title)->toBe('Kept');
    });

    it('creates no second product from one preview', function (): void {
        Http::fake(fakeCreateFlowOffer());
        signInToWizard();
        $probe = probeShop('https://shop.example.com/p/1');

        trackProbedProduct($probe)->assertSessionHasNoErrors();
        // The page reads the shop again on this error.
        trackProbedProduct($probe)->assertSessionHasErrors('draft');

        expect(Product::query()->count())->toBe(1);
    });

    it('does not take a preview another account made', function (): void {
        Http::fake(fakeCreateFlowOffer());
        signInToWizard();
        $probe = probeShop('https://shop.example.com/p/1');
        signInToWizard();

        trackProbedProduct($probe)->assertSessionHasErrors('draft');

        expect(Product::query()->count())->toBe(0);
    });

    it('says the product is tracked when the person is done', function (): void {
        $product = Product::factory()->for(signInToWizard())->create(['title' => 'Coffee beans']);

        $this->put(route('app.products.alert.update', $product), alertFields(wizardStep($product, 3)))
            ->assertRedirect(route('app.products.show', $product))
            ->assertInertiaFlash('toast.heading', 'Product created')
            ->assertInertiaFlash('toast.text', 'Now tracking Coffee beans.');
    });
});

/** A product from a link, so it has a price and a reference. */
function wizardProduct(string $price = '50.00', string $title = 'Demo Item'): Product
{
    Http::fake(fakeCreateFlowOffer(price: $price, title: $title));
    trackProbedProduct(probeShop('https://shop.example.com/p/1'))->assertSessionHasNoErrors();

    return Product::query()->sole();
}

describe('step 3, the alert', function (): void {
    it('stores the alert a person sets', function (): void {
        signInToWizard();
        $product = wizardProduct();

        $this->put(route('app.products.alert.update', $product), alertFields(wizardStep($product, 3), ['unit_price_target' => '40']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('app.products.show', $product));

        // No shop states a size, so the price is for the pack at the one shop.
        expect((string) $product->refresh()->unit_price_target)->toBe('40.0000')
            ->and($product->unit_price_target_unit)->toBe('pack')
            ->and($product->unit_price_target_shop_id)->toBe($product->shops()->sole()->id);
    });

    it('refuses a target of zero, as the edit page does', function (): void {
        signInToWizard();
        $product = wizardProduct();

        $this->put(route('app.products.alert.update', $product), alertFields(wizardStep($product, 3), ['unit_price_target' => '0']))
            ->assertSessionHasErrors('unit_price_target');

        expect($product->refresh()->unit_price_target)->toBeNull();
    });

    it('offers a price per unit when a shop states a pack size, and stores it', function (): void {
        signInToWizard();
        $product = wizardProduct(price: '4.00', title: 'Crisps 500 g');
        $page = wizardStep($product, 3);

        expect($page->inertiaProps('alert.packs.0.pack'))->toBe('500 g')
            ->and($page->inertiaProps('alert.pinnablePacks'))->toBe([]);

        $this->put(route('app.products.alert.update', $product), alertFields($page, ['unit_price_target' => '6']))->assertSessionHasNoErrors();

        expect((string) $product->refresh()->unit_price_target)->toBe('6.0000');
    });

    it('asks for the price of one shop\'s pack when no shop states a size', function (): void {
        signInToWizard();
        $page = wizardStep(wizardProduct(), 3);

        expect($page->inertiaProps('alert.unit'))->toBe('pack')
            ->and($page->inertiaProps('alert.packs'))->toBe([])
            ->and($page->inertiaProps('alert.pinnablePacks'))->toHaveCount(1);
    });

    it('keeps the alert a reopened product already has', function (): void {
        $product = Product::factory()->for(signInToWizard())->create([
            'currency' => 'EUR', 'unit_price_target' => '0.5000', 'unit_price_target_unit' => 'g',
        ]);
        Shop::factory()->for($product)->create([
            'currency' => 'EUR', 'current_price' => '3.00', 'pack_quantity' => '500.00', 'pack_unit' => 'g',
        ]);
        $page = wizardStep($product, 3);

        expect($page->inertiaProps('alert.target'))->toBe('0.5');

        $this->put(route('app.products.alert.update', $product), alertFields($page))->assertSessionHasNoErrors();
        $product->refresh();

        expect((string) $product->unit_price_target)->toBe('0.5000')->and($product->unit_price_target_unit)->toBe('g');
    });

    it('finishes a product with no price yet without a target field', function (): void {
        $product = Product::factory()->for(signInToWizard())->create();
        $page = wizardStep($product, 3);

        expect($page->inertiaProps('alert.packs'))->toBe([])->and($page->inertiaProps('alert.pinnablePacks'))->toBe([]);

        $this->put(route('app.products.alert.update', $product), alertFields($page))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('app.products.show', $product));
    });
});

it('redirects an old by-hand link whose idea is not a string', function (): void {
    signInToWizard();

    $this->get('/app/products/create-manual?idea[]=coffee')->assertRedirect(route('app.products.create', ['mode' => 'manual']));
});

it('offers only the photos a shop reported', function (): void {
    $product = Product::factory()->for(signInToWizard())->create(['image_url' => null]);
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1'])->forceFill(['image_url' => 'https://ah.nl/pack.jpg'])->save();

    expect(wizardStep($product, 1)->inertiaProps('shopImages'))->toHaveCount(1)
        ->and(wizardStep($product, 1)->inertiaProps('shopImages.0.url'))->toBe('https://ah.nl/pack.jpg');
});

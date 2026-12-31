<?php declare(strict_types=1);

use App\Jobs\DiscoverWebShops;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Models\WebDiscovery;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    Cache::flush();
    Queue::fake();
});

it('lists the shops and offers the add-shop form, with its suggestions in a request of their own', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['currency' => 'EUR']);
    Shop::factory()->for($product)->create(['url' => 'https://ah.nl/p/1', 'current_price' => '2.49']);
    $this->actingAs($user);

    wizardStep($product, 2)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->has('shops.list', 1)
        ->where('shops.list.0.shop.host', 'ah.nl')
        ->where('shops.list.0.price', '€2.49')
        ->where('shops.canAdd', true)
        ->missing('shopSuggestions')
        ->loadDeferredProps(fn (AssertableInertia $loaded): AssertableInertia => $loaded->has('shopSuggestions.catalogue')));
});

it('shows the shop limit instead of the form on a free product with 4 shops', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create(['currency' => 'EUR']);
    Shop::factory()->count(4)->for($product)->create();
    $this->actingAs($user);

    $page = wizardStep($product, 2);

    expect($page->inertiaProps('shops.canAdd'))->toBeFalse()
        ->and($page->inertiaProps('shops.limit'))->toBe(4)
        // Nothing could be done with a suggestion, so none is looked up.
        ->and($page->inertiaPage()['deferredProps'] ?? [])->toBe([]);
});

it('tells a product saved by hand whether adding a shop starts a web search', function (bool $searchesWeb): void {
    $user = User::factory()->create(['shop_checks' => $searchesWeb]);

    if ($searchesWeb) {
        subscribeUser($user);
    }

    $product = Product::factory()->for($user)->create();
    $this->actingAs($user);

    $page = wizardStep($product, 2);

    expect($page->inertiaProps('shops.list'))->toBe([])
        ->and($page->inertiaProps('shops.searchesWeb'))->toBe($searchesWeb);
})->with([
    // Only an account with the AI shop check gets the web search.
    'Pro with AI help' => [true],
    'free' => [false],
]);

describe('a product saved by hand gets its first shop', function (): void {
    beforeEach(function (): void {
        config()->set('services.serper.key', 'test-key');
        config()->set('services.typesafe.key', 'test-key');
        config()->set('dipcatch.web_discovery.enabled', true);
        config()->set('dipcatch.web_discovery.klarna_leads', false);
    });

    it('starts the web search', function (): void {
        $user = User::factory()->create(['shop_checks' => true]);
        subscribeUser($user);
        $product = Product::factory()->for($user)->create(['currency' => 'EUR']);
        Shop::factory()->for($product)->create();

        $this->actingAs($user)->post(route('app.products.discovery.store', $product))->assertRedirect();

        Queue::assertPushed(DiscoverWebShops::class);
    });

    it('does not start a second search for a product that had one', function (): void {
        $user = User::factory()->create(['shop_checks' => true]);
        subscribeUser($user);
        $product = Product::factory()->for($user)->create(['currency' => 'EUR']);
        Shop::factory()->for($product)->create();
        WebDiscovery::markQueued($product);

        $this->actingAs($user)->post(route('app.products.discovery.store', $product))->assertRedirect();

        Queue::assertNotPushed(DiscoverWebShops::class);
    });
});

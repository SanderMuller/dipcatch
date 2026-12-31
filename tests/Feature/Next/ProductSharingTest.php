<?php declare(strict_types=1);

use App\Models\Product;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    // The public page is throttled through Redis, whose counters outlive the
    // test run: without this, asking for the page a few times turns a later
    // assertion into a 429.
    clearRedisRateLimiter('public-product');
});

it('creates a public link and serves the page behind it', function (): void {
    $user = User::factory()->create();
    subscribeUser($user);
    $product = Product::factory()->create(['user_id' => $user->id, 'share_slug' => null]);

    $this->actingAs($user);

    $this->post(route('app.products.share-link.store', $product))->assertInertiaFlash('message', 'Public link created.');

    $slug = $product->fresh()?->share_slug;

    expect($slug)->toBeString()->and($slug)->toHaveLength(32);

    // The link is only worth anything if the page it points at answers.
    $this->get(route('product.public', ['slug' => $slug]))->assertOk();
});

it('replaces the link and kills the old one', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'share_slug' => str_repeat('a', 32)]);

    $this->actingAs($user);

    $this->put(route('app.products.share-link.update', $product), ['url' => $product->publicShareUrl()]);

    $slug = $product->fresh()?->share_slug;

    expect($slug)->not->toBe(str_repeat('a', 32));

    $this->get(route('product.public', ['slug' => str_repeat('a', 32)]))->assertNotFound();
    $this->get(route('product.public', ['slug' => (string) $slug]))->assertOk();
});

it('withdraws the link so the page stops answering', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'share_slug' => str_repeat('b', 32)]);

    $this->actingAs($user);

    $this->delete(route('app.products.share-link.destroy', $product), ['url' => $product->publicShareUrl()])
        ->assertInertiaFlash('message', 'Public sharing stopped. The link now returns a 404.');

    expect($product->fresh()?->share_slug)->toBeNull();

    $this->get(route('product.public', ['slug' => str_repeat('b', 32)]))->assertNotFound();
});

it('does not overwrite a link another tab just created', function (): void {
    $user = User::factory()->create();
    subscribeUser($user);
    $product = Product::factory()->create(['user_id' => $user->id, 'share_slug' => null]);

    $this->actingAs($user);

    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('sharing.url', null));

    // The other tab shares it while this page still offers to create a link.
    // The conditional update is what stops the second write.
    Product::query()->whereKey($product->id)->update(['share_slug' => str_repeat('c', 32)]);

    $this->post(route('app.products.share-link.store', $product))
        ->assertInertiaFlash('message', 'This product was already shared in another tab.');

    expect($product->fresh()?->share_slug)->toBe(str_repeat('c', 32));
});

it('acts on the link the page is showing, not on a remembered one', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'share_slug' => str_repeat('d', 32)]);

    $this->actingAs($user);

    $shown = openProductPage($product)->inertiaProps('sharing.url');

    // Another tab replaces the link. Stopping or replacing the old one from
    // this page must not take down a link its reader has never seen.
    Product::query()->whereKey($product->id)->update(['share_slug' => str_repeat('e', 32)]);

    $this->delete(route('app.products.share-link.destroy', $product), ['url' => $shown])
        ->assertInertiaFlash('message', 'The link changed in another tab, so nothing was withdrawn.');
    $this->put(route('app.products.share-link.update', $product), ['url' => $shown])
        ->assertInertiaFlash('message', 'The link changed in another tab, so nothing was rotated.');

    expect($product->fresh()?->share_slug)->toBe(str_repeat('e', 32));

    // The answer shows the new link, and that one can be stopped.
    $this->delete(route('app.products.share-link.destroy', $product), ['url' => openProductPage($product)->inertiaProps('sharing.url')])
        ->assertInertiaFlash('message', 'Public sharing stopped. The link now returns a 404.');

    expect($product->fresh()?->share_slug)->toBeNull();
});

it('refuses to share, replace or stop somebody elses link', function (): void {
    $user = User::factory()->create();
    subscribeUser($user);
    $unshared = Product::factory()->create(['share_slug' => null]);
    $shared = Product::factory()->create(['share_slug' => str_repeat('h', 32)]);

    $this->actingAs($user);

    $this->post(route('app.products.share-link.store', $unshared))->assertNotFound();
    $this->put(route('app.products.share-link.update', $shared), ['url' => $shared->publicShareUrl()])->assertNotFound();
    $this->delete(route('app.products.share-link.destroy', $shared), ['url' => $shared->publicShareUrl()])->assertNotFound();

    expect($unshared->fresh()?->share_slug)->toBeNull()
        ->and($shared->fresh()?->share_slug)->toBe(str_repeat('h', 32));
});

it('offers sharing on the product page to a Pro account', function (): void {
    $user = User::factory()->create();
    subscribeUser($user);
    $product = Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('sharing', ['url' => null, 'canShare' => true]));
});

it('shows the link itself once the product is shared', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'share_slug' => str_repeat('f', 32)]);

    $this->actingAs($user);

    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('sharing.url', route('product.public', ['slug' => str_repeat('f', 32)])));
});

it('offers a free account Pro instead of a new public link', function (): void {
    configureStripe();

    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'share_slug' => null]);

    $this->actingAs($user);

    openProductPage($product)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('sharing', ['url' => null, 'canShare' => false])
        ->where('proPitch.canBuy', true));

    $this->post(route('app.products.share-link.store', $product))->assertInertiaFlash('message', 'Public sharing is part of Pro.');

    expect($product->fresh()?->share_slug)->toBeNull();
});

it('keeps a link a free account made before, which it can still replace or stop', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'share_slug' => str_repeat('g', 32)]);

    $this->get(route('product.public', ['slug' => str_repeat('g', 32)]))->assertOk();

    $this->actingAs($user);

    $this->put(route('app.products.share-link.update', $product), ['url' => $product->publicShareUrl()])
        ->assertInertiaFlash('message', 'Public link replaced. The old one stops working now.');
    $this->delete(route('app.products.share-link.destroy', $product), ['url' => $product->fresh()?->publicShareUrl()])
        ->assertInertiaFlash('message', 'Public sharing stopped. The link now returns a 404.');

    expect($product->fresh()?->share_slug)->toBeNull();
});

it('does not let a free account create a first link by replacing one it does not have', function (?string $url): void {
    $user = User::factory()->create();
    $product = Product::factory()->create(['user_id' => $user->id, 'share_slug' => null]);

    $this->actingAs($user);

    $this->put(route('app.products.share-link.update', $product), ['url' => $url]);

    expect($product->fresh()?->share_slug)->toBeNull();
})->with(['no link' => [null], 'a made-up link' => ['https://dipcatch.test/p/abc']]);

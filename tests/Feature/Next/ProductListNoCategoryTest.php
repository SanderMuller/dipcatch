<?php declare(strict_types=1);

use App\Enums\ProductCategory;
use App\Models\Product;
use App\Models\User;

beforeEach(function (): void {
    config()->set('services.typesafe.key', 'test-key');
    configureStripe();
});

it('lists only the products without a category under No category', function (): void {
    $user = User::factory()->create();
    Product::factory()->categorised(ProductCategory::CoffeeTea)->create(['user_id' => $user->id, 'title' => 'Aroma Rood']);
    Product::factory()->create(['user_id' => $user->id, 'title' => 'Unsorted thing']);
    Product::factory()->create(['title' => 'Somebody elses unsorted thing']);

    $this->actingAs($user);

    expect(productList()->inertiaProps('offersNoCategory'))->toBeTrue()
        ->and(listedTitles(['category' => 'none']))->toBe(['Unsorted thing']);
});

it('offers No category only while a product has none, or while it is selected', function (): void {
    $user = User::factory()->create();
    Product::factory()->categorised(ProductCategory::CoffeeTea)->create(['user_id' => $user->id]);

    $this->actingAs($user);

    expect(productList()->inertiaProps('offersNoCategory'))->toBeFalse();

    // Its last product was just sorted: the entry stays, and says the list is done.
    $list = productList(['category' => 'none']);

    expect($list->inertiaProps('offersNoCategory'))->toBeTrue()
        ->and($list->inertiaProps('products.emptyMessage'))->toBe('Every product has a category.');
});

it('offers Pro to a free account looking at the products without a category', function (): void {
    $user = User::factory()->create();
    Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    expect(productList()->inertiaProps('autoCategoriesPromo'))->toBeNull()
        ->and(productList(['category' => 'none'])->inertiaProps('autoCategoriesPromo'))->not->toBeNull();
});

it('says Try Pro while checkout would start a free trial, and Get Pro once it would not', function (): void {
    $user = User::factory()->create();
    Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    // The button says "Try Pro" with a trial, "Get Pro" without.
    config()->set('plans.stripe.trial_days', 14);
    expect(productList(['category' => 'none'])->inertiaProps('autoCategoriesPromo'))->toBe(['offersTrial' => true]);

    config()->set('plans.stripe.trial_days', 0);
    expect(productList(['category' => 'none'])->inertiaProps('autoCategoriesPromo'))->toBe(['offersTrial' => false]);
});

it('does not sell Pro to a Pro account', function (): void {
    $user = User::factory()->create();
    subscribeUser($user);
    Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    expect(productList(['category' => 'none'])->inertiaProps('autoCategoriesPromo'))->toBeNull();
});

it('does not sell Pro while checkout is closed', function (): void {
    config()->set('plans.enabled', false);
    $user = User::factory()->create();
    Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    expect(productList(['category' => 'none'])->inertiaProps('autoCategoriesPromo'))->toBeNull();
});

it('does not sell Pro to an account blocked from billing', function (): void {
    $user = User::factory()->create(['billing_blocked_at' => now()]);
    Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    expect(productList(['category' => 'none'])->inertiaProps('autoCategoriesPromo'))->toBeNull();
});

it('does not sell a feature this install has switched off', function (): void {
    config()->set('services.typesafe.key', '');
    $user = User::factory()->create();
    Product::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    expect(productList(['category' => 'none'])->inertiaProps('autoCategoriesPromo'))->toBeNull();
});

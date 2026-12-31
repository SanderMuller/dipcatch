<?php declare(strict_types=1);

use App\Models\User;
use Inertia\Testing\AssertableInertia;

test('without a key the page offers no AI features, and still shows the hidden shops', function (): void {
    config()->set('services.typesafe.key', '');

    $this->actingAs(User::factory()->create())
        ->get(route('product-features.edit'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('settings/product-features')
            ->where('hasProductFeatures', false)
            ->where('hiddenShops', []));
});

test('a free account sees what each AI check does, and the way to Pro instead of a switch it cannot use', function (): void {
    config()->set('services.typesafe.key', 'test-key');
    configureStripe();

    $this->actingAs(User::factory()->create())
        ->get(route('product-features.edit'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('hasProductFeatures', true)
            ->where('features.0.column', 'shop_checks')
            ->where('features.0.allowed', false)
            ->where('features.1.column', 'auto_categories')
            ->where('features.1.label', 'Automatic categories')
            ->where('features.1.allowed', false)
            ->where('features.1.does.0', 'Files every product you add into a category.')
            ->where('proPitch.canBuy', true));
});

test('a Pro account may switch both features', function (): void {
    config()->set('services.typesafe.key', 'test-key');
    $user = User::factory()->create(['auto_categories' => true]);
    subscribeUser($user);

    $this->actingAs($user)
        ->get(route('product-features.edit'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('features.0.allowed', true)
            ->where('features.0.on', false)
            ->where('features.1.allowed', true)
            ->where('features.1.on', true)
            ->where('proPitch', null));
});

test('save persists the automatic categories choice', function (): void {
    config()->set('services.typesafe.key', 'test-key');
    $user = User::factory()->create(['auto_categories' => false]);

    $this->actingAs($user)
        ->patch(route('product-features.update'), ['auto_categories' => true, 'shop_checks' => false])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['variant' => 'success', 'text' => 'Saved.']);

    expect($user->refresh()->auto_categories)->toBeTrue();
});

test('save persists the shop-check choice, off until the person switches it on', function (): void {
    config()->set('services.typesafe.key', 'test-key');
    $user = User::factory()->create();
    $this->actingAs($user);

    expect($user->refresh()->shop_checks)->toBeFalse();

    $this->patch(route('product-features.update'), ['auto_categories' => false, 'shop_checks' => true])->assertSessionHasNoErrors();

    expect($user->refresh()->shop_checks)->toBeTrue()
        ->and($user->wantsShopChecks())->toBeFalse();

    subscribeUser($user);

    expect($user->refresh()->wantsShopChecks())->toBeTrue();
});

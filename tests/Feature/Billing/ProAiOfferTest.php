<?php declare(strict_types=1);

use App\Jobs\CategoriseExistingProduct;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Laravel\Cashier\Subscription;

beforeEach(function (): void {
    config()->set('services.typesafe.key', 'test-key');
});

/**
 * @param  array<model-property<User>, mixed>  $attributes
 */
function proForOffer(array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    subscribeUser($user);

    return $user->refresh();
}

/**
 * The features a page offers this account.
 *
 * @return list<string>
 */
function aiOfferOf(User $user): array
{
    $offer = test()->actingAs($user)->get(route('app.changelog'))->assertOk()->inertiaProps('aiOffer');

    return is_array($offer) ? array_values(array_filter(array_column($offer, 'value'), is_string(...))) : [];
}

test('a Pro account with AI features off is asked once, on any app page', function (): void {
    $user = proForOffer(['shop_checks' => true]);
    $this->actingAs($user);

    expect(aiOfferOf($user))->toBe(['categories']);

    $this->post(route('app.ai-offer.shown'))->assertNoContent();

    expect(aiOfferOf($user))->toBeEmpty()
        ->and($user->refresh()->ai_offer_shown_at)->not->toBeNull();
});

test('nobody is asked who cannot use it, has both on, or was asked before', function (User $user): void {
    expect(aiOfferOf($user))->toBeEmpty();
})->with([
    'free account' => fn (): User => User::factory()->create(),
    'both on' => fn (): User => proForOffer(['shop_checks' => true, 'auto_categories' => true]),
    'asked before' => fn (): User => proForOffer(['ai_offer_shown_at' => now()->subYear()]),
]);

test('nobody is asked where the AI is not set up', function (): void {
    config()->set('services.typesafe.key', '');

    expect(aiOfferOf(proForOffer()))->toBeEmpty();
});

test('switch on ignores a feature the plan no longer allows', function (): void {
    $lapsed = proForOffer();
    Subscription::query()->where('user_id', $lapsed->id)->update(['stripe_status' => 'canceled', 'ends_at' => now()->subDay()]);

    $this->actingAs($lapsed->refresh())->post(route('app.ai-offer.accept'), ['features' => ['categories', 'shop_checks']])->assertRedirect();

    expect($lapsed->refresh()->auto_categories)->toBeFalse()
        ->and($lapsed->shop_checks)->toBeFalse();
});

test('switch on refuses a feature that does not exist', function (): void {
    $this->actingAs(proForOffer())->post(route('app.ai-offer.accept'), ['features' => ['everything']])->assertSessionHasErrors('features.0');
});

test('switch on turns on the ticked features and starts their work', function (): void {
    Queue::fake();
    $user = proForOffer();
    Product::factory()->for($user)->create(['category' => null]);

    $this->actingAs($user)->post(route('app.ai-offer.accept'), ['features' => ['categories']])->assertRedirect()->assertInertiaFlash('toast.variant', 'success');

    $user->refresh();
    expect($user->auto_categories)->toBeTrue()
        ->and($user->shop_checks)->toBeFalse();
    Queue::assertPushed(CategoriseExistingProduct::class, 1);
});

test('the offer opens on the page that sees the payment go through', function (): void {
    $user = User::factory()->create();

    expect(aiOfferOf($user))->toBeEmpty();

    subscribeUser($user);

    expect(aiOfferOf($user->refresh()))->toBe(['categories', 'shop_checks']);
});

test('after checkout the billing page asks until Stripe made the account Pro, and the Pro dialog follows', function (): void {
    $user = User::factory()->create();
    $props = 'billing,auth,proPitch,aiOffer';

    $this->actingAs($user)->get(route('app.billing', ['checkout' => 'done']))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('checkoutDone', true)
        ->where('billing.isPro', false)
        ->where('aiOffer', null)
        ->reloadOnly($props, fn (AssertableInertia $reload): AssertableInertia => $reload->where('billing.isPro', false)));

    subscribeUser($user);

    $this->actingAs($user->refresh())->get(route('app.billing', ['checkout' => 'done']))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->reloadOnly($props, fn (AssertableInertia $reload): AssertableInertia => $reload
            ->where('billing.isPro', true)
            ->where('auth.user.isPro', true)
            ->has('aiOffer', 2)));
});

test('a billing page reached without a checkout says nothing about one', function (array $query): void {
    $this->actingAs(proForOffer())->get(route('app.billing', $query))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('checkoutDone', false));
})->with([
    'plain' => [[]],
    'another answer' => [['checkout' => 'cancelled']],
    'a hand-edited address' => [['checkout' => ['done']]],
]);

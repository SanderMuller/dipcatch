<?php declare(strict_types=1);

use App\Billing\ProPrice;
use App\Models\PlaySubscription;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Stripe\WebhookSignature;

/** What the app may sell, and what it says about the plan. */
beforeEach(function (): void {
    Cache::flush();
    Http::preventStrayRequests();
    configurePlayBilling();
    $this->travelTo('2027-01-10 12:00:00');
});

test('an account that may buy gets what the purchase needs, with an id that never changes', function (): void {
    $me = mobileUser();

    $billing = $this->getJson('/api/mobile/v1/me')->assertOk()->json('billing');
    $id = $me->fresh()?->play_account_id;

    expect(Str::isUuid($id))->toBeTrue()
        ->and($billing)->toBe([
            'can_buy' => true,
            'product' => 'pro',
            'base_plans' => ['monthly' => 'monthly', 'yearly' => 'yearly'],
            'play_account_id' => $id,
            'trial_days' => 14,
            'manage_in_play' => false,
            'pro' => ['products_max' => 250, 'check_hours' => 6, 'history_days' => 365],
            'status' => ['kind' => 'free', 'date' => null, 'renews' => false],
        ]);

    $this->patchJson('/api/mobile/v1/me', ['store_alerts' => true])->assertOk()->assertJsonPath('billing.play_account_id', $id);
});

test('while the sale is closed nothing is for sale, and an id made before stays', function (?string $id): void {
    Config::set('android.play_billing.enabled', false);
    $me = mobileUser(User::factory()->create(['play_account_id' => $id]));

    $this->getJson('/api/mobile/v1/me')->assertOk()
        ->assertJsonPath('billing.can_buy', false)
        ->assertJsonPath('billing.product', null)
        ->assertJsonPath('billing.base_plans', null)
        ->assertJsonPath('billing.trial_days', null)
        ->assertJsonPath('billing.play_account_id', $id);
    $this->postJson('/api/mobile/v1/billing/trial')->assertJsonPath('error.code', 'not_for_sale');

    expect($me->fresh()?->play_account_id)->toBe($id);
})->with(['none yet' => [null], 'made before' => ['b7f3c1de-0000-4000-8000-000000000001']]);

test('the status names the first thing that decides, and only a free account can buy', function (Closure $give, string $kind, ?string $date, bool $renews, bool $canBuy, bool $manage): void {
    $me = User::factory()->create();
    $give($me);
    mobileUser($me->refresh());

    $this->getJson('/api/mobile/v1/me')->assertOk()
        ->assertJsonPath('billing.status', ['kind' => $kind, 'date' => $date, 'renews' => $renews])
        ->assertJsonPath('billing.can_buy', $canBuy)
        ->assertJsonPath('billing.manage_in_play', $manage);
})->with([
    'free' => [fn (User $me): User => $me, 'free', null, false, true, false],
    'renews' => [fn (User $me) => PlaySubscription::factory()->for($me)->create(['expires_at' => '2027-02-10 12:00:00']), 'play', '2027-02-10T12:00:00Z', true, false, true],
    'ends' => [fn (User $me) => PlaySubscription::factory()->for($me)->canceled()->create(['expires_at' => '2027-02-10 12:00:00']), 'play', '2027-02-10T12:00:00Z', false, false, true],
    'grace period' => [fn (User $me) => PlaySubscription::factory()->for($me)->inGracePeriod()->create(), 'play_grace', '2027-01-13T12:00:00Z', true, false, true],
    'on hold' => [fn (User $me) => PlaySubscription::factory()->for($me)->onHold()->create(), 'play_on_hold', null, false, false, true],
    'paused' => [fn (User $me) => PlaySubscription::factory()->for($me)->onHold()->create(['state' => PlaySubscription::STATE_PAUSED]), 'play_paused', null, false, false, true],
    'ended' => [fn (User $me) => PlaySubscription::factory()->for($me)->expired()->create(), 'free', null, false, true, false],
    'account trial' => [fn (User $me) => $me->forceFill(['trial_ends_at' => '2027-01-20 12:00:00'])->save(), 'account_trial', '2027-01-20T12:00:00Z', false, false, false],
    'on hold during an account trial' => [function (User $me): void {
        PlaySubscription::factory()->for($me)->onHold()->create();
        $me->forceFill(['trial_ends_at' => '2027-01-20 12:00:00'])->save();
    }, 'play_on_hold', null, false, false, true],
    'website' => [function (User $me): void {
        subscribeUser($me);
    }, 'website', null, false, false, false],
    'website and Google Play' => [function (User $me): void {
        subscribeUser($me);
        PlaySubscription::factory()->for($me)->create();
    }, 'website', null, false, false, true],
    'comped, still charged by Google' => [function (User $me): void {
        PlaySubscription::factory()->for($me)->create();
        $me->forceFill(['comped_until' => now()->addYear()])->save();
    }, 'comped', null, false, false, true],
    'blocked, still charged by Google' => [function (User $me): void {
        PlaySubscription::factory()->for($me)->create();
        $me->forceFill(['billing_blocked_at' => now(), 'comped_until' => now()->addYear()])->save();
    }, 'blocked', null, false, false, true],
]);

test('the trial starts once, without a purchase', function (): void {
    $me = mobileUser();

    $this->postJson('/api/mobile/v1/billing/trial')->assertOk()
        ->assertJsonPath('billing.status', ['kind' => 'account_trial', 'date' => now()->addDays(ProPrice::trialDays())->toIso8601ZuluString(), 'renews' => false])
        ->assertJsonPath('billing.trial_days', null)
        ->assertJsonPath('billing.can_buy', false);
    $this->getJson('/api/mobile/v1/me')->assertJsonPath('plan', 'pro');

    $this->postJson('/api/mobile/v1/billing/trial')->assertJsonPath('error.code', 'not_for_sale');
    $this->travel(ProPrice::trialDays() + 1)->days();
    $this->postJson('/api/mobile/v1/billing/trial')->assertJsonPath('error.code', 'not_for_sale');
    $this->getJson('/api/mobile/v1/me')->assertJsonPath('plan', 'free')->assertJsonPath('billing.can_buy', true);

    expect($me->fresh()?->trial_ends_at?->isPast())->toBeTrue();
});

test('an account that may not have the trial is not offered it', function (Closure $give): void {
    $me = User::factory()->create();
    $give($me);
    mobileUser($me->refresh());
    $trialEndsAt = $me->trial_ends_at;

    $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonPath('billing.trial_days', null);
    $this->postJson('/api/mobile/v1/billing/trial')->assertJsonPath('error.code', 'not_for_sale');

    expect($me->fresh()?->trial_ends_at)->toEqual($trialEndsAt);
})->with([
    'had Pro at Stripe' => [function (User $me): void {
        subscribeUser($me, 'canceled', endsAt: now()->subYear());
    }],
    'bought it before' => [fn (User $me) => PlaySubscription::factory()->for($me)->expired()->create()],
    'had the trial' => [fn (User $me) => $me->forceFill(['trial_ends_at' => now()->subYear()])->save()],
    'comped' => [fn (User $me) => $me->forceFill(['comped_until' => now()->addYear()])->save()],
    'blocked' => [fn (User $me) => $me->forceFill(['billing_blocked_at' => now()])->save()],
    'no trial for anyone' => [fn () => Config::set('plans.stripe.trial_days', 0)],
]);

test('an open Stripe checkout is ended before the trial starts, and a paid one refuses it', function (string $status, bool $starts): void {
    $me = mobileUser(User::factory()->create(['stripe_checkout_session_id' => 'cs_1']));
    $sessions = fakeCheckoutSession($status);

    $response = $this->postJson('/api/mobile/v1/billing/trial');

    expect($response->isOk())->toBe($starts)
        ->and($me->fresh()?->trial_ends_at !== null)->toBe($starts)
        ->and($sessions)->toHaveProperty('expired', $starts ? ['cs_1'] : []);
})->with(['open' => ['open', true], 'paid' => ['complete', false]]);

test('a trial does not start while a purchase is being confirmed', function (): void {
    Exceptions::fake();
    Sleep::fake(syncWithCarbon: true);
    $me = mobileUser();
    Cache::lock("billing:play:{$me->id}", 60)->get();

    $this->postJson('/api/mobile/v1/billing/trial')->assertServiceUnavailable()->assertJsonPath('error.code', 'try_again_later');

    expect($me->fresh()?->trial_ends_at)->toBeNull();
});

/**
 * Stripe's own request, through the real route: the signature is checked, and
 * Cashier's handlers run.
 */
function stripeSubscriptionEvent(string $type, string $status): void
{
    $body = json_encode([
        'id' => "evt_{$status}",
        'type' => "customer.subscription.{$type}",
        'data' => ['object' => [
            'id' => 'sub_unpaid',
            'customer' => 'cus_robin',
            'status' => $status,
            'metadata' => ['type' => 'pro'],
            'items' => ['data' => [['id' => 'si_1', 'quantity' => 1, 'price' => ['id' => 'price_1', 'product' => 'prod_1']]]],
        ]],
    ], JSON_THROW_ON_ERROR);

    // Stripe is nobody's session.
    app('auth')->forgetGuards();
    app('auth')->shouldUse('web');

    test()->call('POST', '/stripe/webhook', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => WebhookSignature::generateSignatureHeader($body, 'whsec_1'),
    ], content: $body)->assertOk();
}

test('a checkout at Stripe that was never paid does not give the trial back', function (): void {
    $me = mobileUser(User::factory()->create(['stripe_id' => 'cus_robin']));
    $this->postJson('/api/mobile/v1/billing/trial')->assertOk();
    $this->travel(ProPrice::trialDays() + 1)->days();

    stripeSubscriptionEvent('created', 'incomplete');
    expect($me->refresh()->trial_ends_at)->toBeNull()->and($me->subscriptions()->count())->toBe(1);
    stripeSubscriptionEvent('updated', 'incomplete_expired');
    expect($me->subscriptions()->count())->toBe(0);

    mobileUser($me->refresh());
    $this->postJson('/api/mobile/v1/billing/trial')->assertJsonPath('error.code', 'not_for_sale');
    expect($me->refresh()->qualifiesForTrial())->toBeFalse();
});

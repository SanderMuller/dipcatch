<?php declare(strict_types=1);

use App\Actions\Users\DeleteUser;
use App\Billing\PlanSource;
use App\Billing\ProPitch;
use App\Billing\ProUsers;
use App\Billing\StripeCustomers;
use App\Filament\Admin\Resources\Subscribers\Pages\ListSubscribers;
use App\Filament\Admin\Resources\Subscribers\Tables\SubscribersTable;
use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Filament\Admin\Widgets\SubscriptionOverviewWidget;
use App\Models\PlaySubscription;
use App\Models\Product;
use App\Models\User;
use App\Services\Google\GoogleApiFailed;
use App\Support\MarketingUrl;
use Filament\Facades\Filament;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\DomCrawler\Crawler;

use function Pest\Livewire\livewire;

/** What a purchase in Google Play gives, and what it stops the website from selling. */
beforeEach(function (): void {
    Cache::flush();
    Http::preventStrayRequests();
    configurePlayBilling();
});

function cancelsAtGoogle(string $token): bool
{
    return Http::recorded(static fn (Request $request): bool => $request->url() === playPurchasesUrl("subscriptionsv2/tokens/{$token}:cancel"))->isNotEmpty();
}

test('the plan and the list of Pro accounts agree about every purchase', function (Closure $give, PlanSource $source): void {
    $user = User::factory()->create();
    $give($user);
    $user->refresh();

    expect($user->planSource())->toBe($source)
        ->and(ProUsers::ids()->where('id', $user->id)->exists())->toBe($user->isPro());
})->with([
    'active' => [fn (User $user) => PlaySubscription::factory()->for($user)->create(), PlanSource::PlaySubscription],
    'canceled, still paid' => [fn (User $user) => PlaySubscription::factory()->for($user)->canceled()->create(), PlanSource::PlaySubscription],
    'in the grace period' => [fn (User $user) => PlaySubscription::factory()->for($user)->inGracePeriod()->create(), PlanSource::PlaySubscription],
    'an ended one after a running one' => [function (User $user): void {
        PlaySubscription::factory()->for($user)->create();
        PlaySubscription::factory()->for($user)->expired()->create();
    }, PlanSource::PlaySubscription],
    'on hold' => [fn (User $user) => PlaySubscription::factory()->for($user)->onHold()->create(), PlanSource::None],
    'expired' => [fn (User $user) => PlaySubscription::factory()->for($user)->expired()->create(), PlanSource::None],
    'pending' => [fn (User $user) => PlaySubscription::factory()->for($user)->pending()->create(), PlanSource::None],
    'refused' => [fn (User $user) => PlaySubscription::factory()->for($user)->refused()->create(), PlanSource::None],
    'blocked' => [function (User $user): void {
        PlaySubscription::factory()->for($user)->create();
        $user->forceFill(['billing_blocked_at' => now()])->save();
    }, PlanSource::Blocked],
    'comped' => [function (User $user): void {
        PlaySubscription::factory()->for($user)->create();
        $user->forceFill(['comped_until' => now()->addYear()])->save();
    }, PlanSource::Comp],
    'beside Stripe' => [function (User $user): void {
        PlaySubscription::factory()->for($user)->create();
        subscribeUser($user);
    }, PlanSource::Subscription],
    'during an account trial' => [function (User $user): void {
        PlaySubscription::factory()->for($user)->create();
        $user->forceFill(['trial_ends_at' => now()->addDay()])->save();
    }, PlanSource::PlaySubscription],
]);

test('there is one trial for the app and the website together', function (Closure $give, bool $qualifies): void {
    $user = User::factory()->create();
    $give($user);

    expect($user->refresh()->qualifiesForTrial())->toBe($qualifies);
})->with([
    'nothing yet' => [fn (User $user): User => $user, true],
    'an ended purchase' => [fn (User $user) => PlaySubscription::factory()->for($user)->expired()->create(), false],
    'an ended account trial' => [fn (User $user) => $user->forceFill(['trial_ends_at' => now()->subYear()])->save(), false],
]);

test('the website sells nothing beside a purchase Google may charge for', function (): void {
    Config::set('services.typesafe.key', 'test-key');
    $user = User::factory()->create();
    PlaySubscription::factory()->for($user)->onHold()->create();
    Product::factory()->count(3)->for($user)->create(['category' => null]);
    $this->actingAs($user);

    expect(ProPitch::for($user)?->canBuy)->toBeFalse();
    $this->get(route('app.pro'))->assertRedirect(route('app.billing'));
    $this->get(route('app.changelog'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('auth.user.canUpgrade', false));
    expect(productList(['category' => 'none'])->inertiaProps('autoCategoriesPromo'))->toBeNull();
    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('billing')
        ->where('billing.comparison', null)
        ->where('billing.notOnSale', false));
    $this->get(route('pricing'))
        ->assertOk()
        ->assertDontSeeHtml('/billing/checkout');
    // Stripe is not asked: a stray request would fail this test.
    $this->post('/billing/checkout')->assertRedirect('/app/billing');
    expect($user->fresh()?->stripe_id)->toBeNull();
});

test('the pricing page marks only Free as the plan while Google Play holds or pauses the payment', function (string $state, string $lang, string $yourPlan, string $manage): void {
    $user = User::factory()->create();
    PlaySubscription::factory()->for($user)->onHold()->create(['state' => $state]);

    $page = $this->actingAs($user)->get(MarketingUrl::to('pricing', locale: $lang))->assertOk();
    $plans = new Crawler((string) $page->getContent())->filter('thead th[scope=col]');

    expect($plans->eq(0)->text())->toContain($yourPlan)
        ->and($plans->eq(1)->text())->toContain($manage)->not->toContain($yourPlan)
        ->and($plans->eq(1)->filter('a')->attr('href'))->toBe(url('/app/billing'));
})->with([
    'on hold' => PlaySubscription::STATE_ON_HOLD,
    'paused' => PlaySubscription::STATE_PAUSED,
])->with([
    'English' => ['en', 'Your plan', 'Manage your plan'],
    'Dutch' => ['nl', 'Jouw abonnement', 'Beheer je abonnement'],
]);

test('a checkout sees a purchase that is confirmed while it starts', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);
    // The purchase lands after the page's own check, while the checkout waits for its turn.
    Cache::shouldReceive('lock')->once()->with("billing:checkout:{$user->id}", 30)->andReturn(Mockery::mock(Lock::class, ['get' => true]));
    Cache::shouldReceive('lock')->once()->with("billing:play:{$user->id}", 60)->andReturnUsing(static function () use ($user): Lock {
        PlaySubscription::factory()->for($user)->create();

        return Mockery::mock(Lock::class, ['block' => true, 'release' => true]);
    });

    $this->post('/billing/checkout')->assertRedirect('/app/billing');

    expect($user->fresh()?->stripe_checkout_session_id)->toBeNull();
});

test('the billing page says how the account has Pro', function (Closure $give, string $line, bool $managedInPlay, array $notice = []): void {
    $this->travelTo('2027-01-10 12:00:00');
    $user = User::factory()->create();
    $give($user);
    $this->actingAs($user->refresh());

    $this->get(route('app.billing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('billing.status', $line)
        ->where('billing.notice', $notice)
        ->where('billing.playUrl', $managedInPlay ? 'https://play.google.com/store/account/subscriptions?sku=pro&package=eu.dipcatch.app' : null));
})->with([
    'renews' => [fn (User $user) => PlaySubscription::factory()->for($user)->create(['expires_at' => '2027-02-10 12:00:00']), 'Pro through Google Play, renews on 10 February 2027', true],
    'ends' => [fn (User $user) => PlaySubscription::factory()->for($user)->canceled()->create(['expires_at' => '2027-02-10 12:00:00']), 'Pro through Google Play, ends on 10 February 2027', true],
    'grace period' => [fn (User $user) => PlaySubscription::factory()->for($user)->inGracePeriod()->create(), 'Google Play could not take the payment', true],
    'on hold' => [fn (User $user) => PlaySubscription::factory()->for($user)->onHold()->create(), 'Free for 20 products at up to 4 shops each', true, ['play-failed']],
    'paused' => [fn (User $user) => PlaySubscription::factory()->for($user)->onHold()->create(['state' => PlaySubscription::STATE_PAUSED]), 'Free for 20 products at up to 4 shops each', true, ['play-paused']],
    'account trial' => [fn (User $user) => $user->forceFill(['trial_ends_at' => '2027-01-20 12:00:00'])->save(), 'Trial ends 20 January 2027', false],
]);

test('the admin screens name the purchase', function (Closure $make, string $status): void {
    $subscription = $make();
    assert($subscription instanceof PlaySubscription);

    expect(SubscribersTable::status($subscription->user))->toBe($status)
        ->and(SubscribersTable::periodEnd($subscription->user))->toBe($subscription->expires_at?->isoFormat('D MMM YYYY'));

    $this->actingAs(User::factory()->create(['is_admin' => true]));
    Filament::setCurrentPanel('admin');
    livewire(SubscriptionOverviewWidget::class)->assertSee('1 paying');
    livewire(ListUsers::class)->assertOk()->assertSee('Google Play');
})->with([
    'active' => [fn (): PlaySubscription => PlaySubscription::factory()->create(), 'Pro'],
    'canceled' => [fn (): PlaySubscription => PlaySubscription::factory()->canceled()->create(), 'Cancelling'],
    'grace period' => [fn (): PlaySubscription => PlaySubscription::factory()->inGracePeriod()->create(), 'Past due'],
]);

test('more accounts cost the admin screens no more queries', function (string $component): void {
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    Filament::setCurrentPanel('admin');
    $queries = static function () use ($component): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        livewire($component)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    PlaySubscription::factory()->create();
    $queries();
    $one = $queries();
    PlaySubscription::factory()->count(4)->create();

    expect($queries())->toBe($one);
})->with([SubscriptionOverviewWidget::class, ListSubscribers::class, ListUsers::class]);

test('deleting an account ends its renewals at Google, also without a Stripe customer', function (): void {
    $user = User::factory()->create();
    PlaySubscription::factory()->for($user)->create(['purchase_token' => 'running']);
    PlaySubscription::factory()->for($user)->canceled()->create(['purchase_token' => 'canceled']);
    PlaySubscription::factory()->for($user)->create(['purchase_token' => 'missed-its-end', 'expires_at' => now()->subWeek()]);
    PlaySubscription::factory()->for($user)->create(['purchase_token' => 'missed-its-renewal', 'expires_at' => now()->subWeek()]);
    PlaySubscription::factory()->for($user)->refused()->create(['purchase_token' => 'refused']);
    PlaySubscription::factory()->for($user)->pending()->create(['purchase_token' => 'pending']);
    fakePlay([
        'running' => playPurchase(),
        'canceled' => playPurchase('CANCELED', ['autoRenewingPlan' => ['autoRenewEnabled' => false]]),
        'missed-its-end' => playPurchase('EXPIRED', ['expiryTime' => now()->subWeek()->toIso8601ZuluString()]),
        'missed-its-renewal' => playPurchase(),
    ]);

    resolve(DeleteUser::class)($user, $user);

    expect(User::query()->whereKey($user->id)->exists())->toBeFalse()
        ->and(PlaySubscription::query()->count())->toBe(0)
        ->and(array_map(cancelsAtGoogle(...), ['running', 'missed-its-renewal']))->toBe([true, true])
        ->and(array_map(cancelsAtGoogle(...), ['canceled', 'missed-its-end', 'refused', 'pending']))->toBe([false, false, false, false]);
});

test('an account is not deleted while a purchase is being confirmed', function (): void {
    Sleep::fake(syncWithCarbon: true);
    $user = User::factory()->create();
    Cache::lock("billing:play:{$user->id}", 60)->get();

    expect(static fn () => resolve(DeleteUser::class)($user, $user))->toThrow(LockTimeoutException::class)
        ->and($user->fresh())
        ->not->toBeNull();
});

test('an account stays, with Stripe untouched, when Google cannot end the renewals', function (Closure $fake): void {
    $user = User::factory()->create(['stripe_id' => 'cus_robin']);
    PlaySubscription::factory()->for($user)->create(['purchase_token' => 'running']);
    $fake();
    $this->mock(StripeCustomers::class)->shouldNotReceive('delete');

    expect(static fn () => resolve(DeleteUser::class)($user, $user))->toThrow(GoogleApiFailed::class)
        ->and($user->fresh())
        ->not->toBeNull();
})->with([
    'no answer' => [fn () => fakePlay([], unknownStatus: 503)],
    'the cancel fails' => [fn () => fakePlay(['running' => playPurchase()], cancelStatus: 500)],
]);

test('a checkout that started while the deletion waited its turn is closed too', function (): void {
    $user = User::factory()->create();
    // The deletion read the account before the checkout was stored.
    User::query()->whereKey($user->id)->update(['stripe_id' => 'cus_robin', 'stripe_checkout_session_id' => 'cs_1']);
    $sessions = fakeCheckoutSession('open');
    $this->mock(StripeCustomers::class)->shouldReceive('delete')->once()->with('cus_robin');

    resolve(DeleteUser::class)($user, $user);

    expect($sessions)->toHaveProperty('expired', ['cs_1'])
        ->and(User::query()->whereKey($user->id)->exists())->toBeFalse();
});

test('a deletion that was sent twice finds the account gone and does nothing', function (): void {
    $user = User::factory()->create(['stripe_id' => 'cus_robin']);
    $sameUser = $user->fresh();
    assert($sameUser instanceof User);
    $this->mock(StripeCustomers::class)->shouldReceive('delete')->once()->with('cus_robin');

    resolve(DeleteUser::class)($user, $user);
    resolve(DeleteUser::class)($sameUser, $sameUser);

    expect(User::query()->whereKey($user->id)->exists())->toBeFalse()
        ->and($sameUser->getRememberToken())->toBe('');
});

<?php declare(strict_types=1);

use App\Billing\StripeCustomers;
use App\Http\Controllers\Settings\EmailVerificationController;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia;

test('profile information can be updated', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    $this->from(route('profile.edit'))
        ->patch(route('profile.update'), ['name' => 'Test User', 'email' => 'test@example.com', 'current_password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'))
        ->assertInertiaFlash('toast', ['variant' => 'success', 'text' => 'Profile updated.']);

    $user->refresh();

    expect($user->name)->toEqual('Test User')
        ->and($user->email)->toEqual('test@example.com')
        ->and($user->email_verified_at)->toBeNull();
});

test('a new address is refused without the current password', function (?string $password): void {
    $user = User::factory()->create(['email' => 'eigen@example.test']);

    $this->actingAs($user);

    $this->patch(route('profile.update'), ['name' => $user->name, 'email' => 'nieuw@example.test', 'current_password' => $password ?? ''])
        ->assertSessionHasErrors('current_password');

    $user->refresh();

    expect($user->email)->toBe('eigen@example.test')
        ->and($user->email_verified_at)->not->toBeNull();
})->with([
    'no password' => [null],
    'wrong password' => ['wrong-password'],
]);

test('email verification status is unchanged when email address is unchanged', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    $this->patch(route('profile.update'), ['name' => 'Test User', 'email' => $user->email])->assertSessionHasNoErrors();

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('an address another account holds is refused in any case', function (): void {
    User::factory()->create(['email' => 'bezet@example.test']);

    $this->actingAs(User::factory()->create());

    $this->patch(route('profile.update'), ['name' => 'Test User', 'email' => 'Bezet@Example.test', 'current_password' => 'password'])
        ->assertSessionHasErrors(['email' => __('validation.unique', ['attribute' => 'email'])]);
});

test('retyping the own address in capitals keeps it verified', function (): void {
    $user = User::factory()->create(['email' => 'eigen@example.test']);

    $this->actingAs($user);

    $this->patch(route('profile.update'), ['name' => $user->name, 'email' => 'Eigen@Example.test'])->assertSessionHasNoErrors();

    $user->refresh();

    expect($user->email)->toBe('eigen@example.test')
        ->and($user->email_verified_at)->not->toBeNull();
});

test('an address the lower-case backfill skipped can still save a new name', function (): void {
    // Two rows differing only in case: the backfill left the second as it was.
    User::factory()->create(['email' => 'dubbel@example.test']);
    $legacy = User::factory()->create(['email' => 'dubbel-2@example.test']);
    DB::table('users')->where('id', $legacy->id)->update(['email' => 'Dubbel@Example.test']);

    $this->actingAs($legacy->fresh() ?? $legacy);

    $this->patch(route('profile.update'), ['name' => 'Nieuwe Naam', 'email' => 'Dubbel@Example.test'])->assertSessionHasNoErrors();

    expect($legacy->fresh()?->name)->toBe('Nieuwe Naam')
        ->and($legacy->fresh()?->email)->toBe('Dubbel@Example.test');
});

test('user can delete their account', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    $this->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/')
        // The next page React renders makes the browser forget this account's pages.
        ->assertSessionHas(SessionKey::CLEAR_HISTORY, true);

    expect($user->fresh())->toBeNull()
        ->and(auth()->check())->toBeFalse();
});

test('correct password must be provided to delete account', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    $this->delete(route('profile.destroy'), ['password' => 'wrong-password'])
        ->assertSessionHasErrors(['password' => __('validation.current_password')]);

    expect($user->fresh())->not->toBeNull();
});

test('deleting your own account removes the Stripe customer and the rows no foreign key covers', function (): void {
    $user = User::factory()->create(['stripe_id' => 'cus_self']);

    DB::table('sessions')->insert([
        'id' => 'session-self',
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'pest',
        'payload' => '',
        'last_activity' => now()->getTimestamp(),
    ]);

    $deleted = null;

    app()->instance(StripeCustomers::class, new class ($deleted) extends StripeCustomers {
        public function __construct(public ?string &$deleted) {}

        public function delete(string $stripeId): void
        {
            $this->deleted = $stripeId;
        }
    });

    $this->actingAs($user);

    $this->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/');

    expect($deleted)->toBe('cus_self')
        ->and($user->fresh())->toBeNull()
        ->and(DB::table('sessions')->where('id', 'session-self')->exists())->toBeFalse();
});

test('a Stripe failure leaves your account in place and signed in', function (): void {
    $user = User::factory()->create(['stripe_id' => 'cus_self']);

    app()->instance(StripeCustomers::class, new class extends StripeCustomers {
        public function delete(string $stripeId): void
        {
            throw new RuntimeException('Stripe is unreachable');
        }
    });

    $this->actingAs($user);

    $this->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasErrors(['password' => 'Your account could not be deleted right now. Please try again in a moment.']);

    expect($user->fresh())->not->toBeNull()
        ->and(auth()->check())->toBeTrue();
});

test('the verification link can be sent again only so often', function (): void {
    Notification::fake();

    $user = User::factory()->unverified()->create();
    $this->actingAs($user);

    for ($attempt = 1; $attempt <= EmailVerificationController::RESENDS_PER_HOUR; $attempt++) {
        $this->post(route('profile.verification'))->assertInertiaFlash('toast.variant', 'info');
    }

    $this->post(route('profile.verification'))->assertInertiaFlash('toast.variant', 'danger');

    Notification::assertSentToTimes($user, VerifyEmail::class, EmailVerificationController::RESENDS_PER_HOUR);
});

test('a verified account gets no new verification link', function (): void {
    Notification::fake();

    $this->actingAs(User::factory()->create())
        ->post(route('profile.verification'))
        ->assertRedirect('/app');

    Notification::assertNothingSent();
});

test('only a verified account can delete itself', function (): void {
    $user = User::factory()->unverified()->create();
    $this->actingAs($user);

    $this->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('emailVerified', false));
    $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect(route('verification.notice'));

    expect($user->fresh())->not->toBeNull();
});

test('the settings actions are for signed-in accounts', function (string $method, string $route, array $parameters): void {
    $this->call($method, route($route, $parameters))->assertRedirect(route('login'));
})->with([
    'profile' => ['PATCH', 'profile.update', []],
    'delete account' => ['DELETE', 'profile.destroy', []],
    'verification link' => ['POST', 'profile.verification', []],
    'regional' => ['PATCH', 'profile.regional', []],
    'usage tracking' => ['PATCH', 'profile.usage-tracking', []],
    'notifications' => ['PATCH', 'notifications.update', []],
    'test notification' => ['POST', 'notifications.test', []],
    'product features' => ['PATCH', 'product-features.update', []],
    'hidden shop' => ['DELETE', 'app.hidden-shops.destroy', ['host' => 'spar.nl']],
    'password' => ['PUT', 'security.password', []],
    'sign out everywhere' => ['POST', 'security.sign-out-everywhere', []],
]);

test('settings that need a verified address are closed before it is verified', function (string $method, string $route, array $parameters): void {
    $this->actingAs(User::factory()->unverified()->create())
        ->call($method, route($route, $parameters))
        ->assertRedirect(route('verification.notice'));
})->with([
    'notifications page' => ['GET', 'notifications.edit', []],
    'notifications' => ['PATCH', 'notifications.update', []],
    'test notification' => ['POST', 'notifications.test', []],
    'product features page' => ['GET', 'product-features.edit', []],
    'product features' => ['PATCH', 'product-features.update', []],
    'hidden shop' => ['DELETE', 'app.hidden-shops.destroy', ['host' => 'spar.nl']],
    'appearance page' => ['GET', 'appearance.edit', []],
    'security page' => ['GET', 'security.edit', []],
    'password' => ['PUT', 'security.password', []],
    'sign out everywhere' => ['POST', 'security.sign-out-everywhere', []],
]);

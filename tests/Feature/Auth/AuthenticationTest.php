<?php declare(strict_types=1);

use App\Models\User;
use App\Providers\FortifyServiceProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Laravel\Fortify\Features;

test('login screen can be rendered', function (): void {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('auth/login')
            ->where('title', 'Sign in to DipCatch')
            ->where('passkeys', true)
            ->where('canResetPassword', true)
            ->where('canRegister', true));
});

test('the sign-in pages offer the providers that are set up, Google first', function (string $page): void {
    configureSocialProviders();

    $this->get(route($page))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $inertia): AssertableInertia => $inertia
            ->where('providers', [['value' => 'google', 'label' => 'Google'], ['value' => 'apple', 'label' => 'Apple']]));
})->with(['login', 'register']);

test('login screen hides a provider that is not fully set up', function (): void {
    configureSocialProviders();

    // Apple keeps its client id but loses the route to a client secret, which
    // is the state a deployer lands in halfway through the Apple setup.
    config()->set('services.apple', [
        'client_id' => 'apple-client-id',
        'redirect' => 'https://dipcatch.test/auth/apple/callback',
    ]);

    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('providers', [['value' => 'google', 'label' => 'Google']]));
});

test('login and register screens show no social login until the env values are set', function (string $page): void {
    config()->set('services.google', []);
    config()->set('services.apple', []);

    $this->get(route($page))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $inertia): AssertableInertia => $inertia->where('providers', []));
})->with(['login', 'register']);

test('users can authenticate using the login screen', function (): void {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/app');

    $this->assertAuthenticated();
});

test('users can not authenticate with invalid password', function (): void {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertSessionHasErrorsIn('email');

    $this->assertGuest();
});

test('users with two factor enabled are redirected to two factor challenge', function (): void {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->withTwoFactor()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
});

test('users can logout', function (): void {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('home'));

    $this->assertGuest();
});

test('login screen omits passkeys when the feature is disabled', function (): void {
    config()->set('fortify.features', [
        Features::registration(),
        Features::resetPasswords(),
        Features::emailVerification(),
        Features::twoFactorAuthentication(),
    ]);

    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('passkeys', false));
});

test('a password changed elsewhere ends this session', function (): void {
    // Claiming a squatted account resets its password. A Redis session is keyed
    // by its id, not the user, so the squatter's browser must be ended by the
    // password hash it no longer matches.
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->get('/app')->assertOk();

    DB::table('users')->where('id', $user->id)->update(['password' => Hash::make('a-new-password')]);
    // A new request reads the user afresh; the test keeps one guard, which
    // would otherwise hand back the model it cached before the change.
    auth()->forgetGuards();

    $this->get('/app')->assertRedirect(route('login'));
    $this->assertGuest();
});

test('guesses at one account from many addresses run out too', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();

    for ($attempt = 1; $attempt <= FortifyServiceProvider::LOGINS_PER_ACCOUNT_PER_HOUR; $attempt++) {
        $this->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$attempt}"])
            ->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors('email');
    }

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.1'])
        ->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => __('Too many sign-in attempts for this account. Try again later, or reset your password.')]);
    $this->assertGuest();

    // Another account is not affected, and the account signs in again an hour later.
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.1'])
        ->post(route('login.store'), ['email' => $other->email, 'password' => 'password'])
        ->assertSessionHasNoErrors();
    $this->post(route('logout'));

    $this->travel(1)->hours();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.1'])
        ->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($user);
});

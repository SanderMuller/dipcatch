<?php declare(strict_types=1);

use App\Models\Invitation;
use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse;
use Laravel\Passport\ClientRepository;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\mock;

/*
 * The sign-in forms are sent in the background. A page React does not render
 * must then open as a normal address (409 with `X-Inertia-Location`); followed
 * in the background it would show as an error, and a sign-in for the app or
 * for Claude would never finish.
 */

/**
 * @param  array<string, mixed>  $data
 * @return TestResponse<Response>
 */
function sendAuthForm(string $url, array $data): TestResponse
{
    return test()->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html, application/xhtml+xml'])->post($url, $data);
}

function assistantAuthorizeUrl(): string
{
    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('An assistant', ['https://assistant.example/callback'], confidential: false);

    return url('/oauth/authorize?' . http_build_query([
        'client_id' => $client->getKey(),
        'redirect_uri' => 'https://assistant.example/callback',
        'response_type' => 'code',
        'scope' => 'mcp:use',
        'state' => 'state-1',
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', str_repeat('v', 64), true)), '+/', '-_'), '='),
        'code_challenge_method' => 'S256',
    ]));
}

/** As Laravel remembers an address: with its query sorted. */
function rememberedUrl(string $url): string
{
    return Request::create($url)->fullUrl();
}

dataset('pages outside React', [
    'admin' => [fn (): string => url('/admin')],
    'consent screen for an assistant' => [fn (): string => url(assistantAuthorizeUrl())],
    'sign-in from the app' => [fn (): string => url(mobileAuthorizeUrl(mobileClient()))],
]);

test('signing in opens a page outside React with a full page load', function (string $intended): void {
    $user = User::factory()->create(['is_admin' => true]);

    $this->get($intended)->assertRedirect();

    sendAuthForm(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', rememberedUrl($intended));
    $this->assertAuthenticatedAs($user);
})->with('pages outside React');

test('registering opens a page outside React with a full page load', function (string $intended): void {
    $this->get($intended)->assertRedirect();

    sendAuthForm(route('register.store'), ['name' => 'New Person', 'email' => 'new@example.test', 'password' => 'password', 'password_confirmation' => 'password'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', rememberedUrl($intended));
    $this->assertAuthenticated();
})->with('pages outside React');

test('a two-factor code opens a page outside React with a full page load', function (string $intended): void {
    $user = User::factory()->withTwoFactor()->create();
    mock(TwoFactorAuthenticationProvider::class)->shouldReceive('verify')->andReturnTrue();

    $this->get($intended)->assertRedirect();

    sendAuthForm(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
    sendAuthForm(route('two-factor.login.store'), ['code' => '123456', 'recovery_code' => ''])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', rememberedUrl($intended));
    $this->assertAuthenticatedAs($user);
})->with('pages outside React');

test('a passkey sign-in tells the page which address to open', function (string $intended): void {
    $this->get($intended)->assertRedirect();

    // The browser ceremony cannot run here; the answer after it is what counts.
    $request = Request::create(route('passkey.login'), 'POST', server: ['HTTP_ACCEPT' => 'application/json']);
    $request->setLaravelSession(resolve(Session::class));

    $response = TestResponse::fromBaseResponse(resolve(PasskeyLoginResponse::class)->toResponse($request));

    $response->assertOk()->assertJsonPath('redirect', rememberedUrl($intended));
})->with('pages outside React');

test('signing in goes on to a page React renders without a page load', function (): void {
    $user = User::factory()->create();
    $this->get(route('profile.edit'))->assertRedirect(route('login'));

    sendAuthForm(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('profile.edit'));
});

test('signing in renews the token that the next form sends', function (): void {
    $this->get(route('login'));
    $before = csrf_token();
    $user = User::factory()->create();

    sendAuthForm(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $props = $this->flushHeaders()->get(route('profile.edit'))->inertiaProps();

    expect($props['csrfToken'])->toBe(csrf_token())->not->toBe($before);
});

test('a refused sign-in comes back to the form with the message', function (): void {
    $user = User::factory()->create();

    $this->from(route('login'));
    sendAuthForm(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertRedirect(route('login'));

    $this->flushHeaders()->get(route('login'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('errors.email', __('auth.failed')));
});

test('too many sign-ins in a minute answer 429, also to a form sent in the background', function (): void {
    $user = User::factory()->create();

    $this->from(route('login'));

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        sendAuthForm(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])->assertRedirect();
    }

    sendAuthForm(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertTooManyRequests();
    $this->assertGuest();
});

test('redeeming an invitation signs in from a form sent in the background', function (): void {
    $invitation = Invitation::factory()->create(['email' => 'invitee@dipcatch.test']);

    sendAuthForm(route('invitation.redeem', ['token' => $invitation->token]), ['name' => 'Invited Person', 'password' => 'password-123', 'password_confirmation' => 'password-123'])
        ->assertRedirect('/app');
    $this->assertAuthenticated();
});

test('signing out makes the browser forget the pages of the account', function (): void {
    $this->actingAs(User::factory()->create())
        ->post(route('logout'))
        ->assertRedirect('/')
        ->assertSessionHas(SessionKey::CLEAR_HISTORY, true);

    $page = $this->get(route('login'))->viewData('page');
    expect($page)->toMatchArray(['clearHistory' => true]);
});

test('a change sent after the session expired opens the sign-in page', function (string $method, string $route): void {
    // Not a 302: the browser would repeat the method on the sign-in page.
    $this->call($method, route($route), server: ['HTTP_X_INERTIA' => 'true', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'text/html, application/xhtml+xml'])
        ->assertStatus(303)
        ->assertRedirect(route('login'));
})->with([
    'app page' => ['DELETE', 'app.hidden-shops.destroy'],
    'settings page' => ['PATCH', 'notifications.update'],
]);

test('a change sent from a session that was ended elsewhere opens the sign-in page', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('app.changelog'))->assertOk();

    // As "Sign out everywhere" and a new password do.
    $user->forceFill(['password' => 'another-password'])->save();
    auth()->forgetGuards();

    $this->patch(route('notifications.update'), [], ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'])
        ->assertStatus(303)
        ->assertRedirect(route('login'));
});

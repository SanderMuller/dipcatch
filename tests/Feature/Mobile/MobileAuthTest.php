<?php declare(strict_types=1);

use App\Actions\Users\RevokeOAuthAccess;
use App\Console\Commands\MobileClientCommand;
use App\Console\Commands\PruneUnusedOAuthClientsCommand;
use App\Http\Extension\ExtensionScope;
use App\Http\Mobile\LogoutResponse;
use App\Http\Mobile\MobileScope;
use App\Models\MobileDevice;
use App\Models\OAuthClient;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\AccessToken;
use Laravel\Passport\ApiTokenCookieFactory;
use Laravel\Passport\Bridge\ClientRepository as BridgeClientRepository;
use Laravel\Passport\Bridge\Scope;
use Laravel\Passport\Bridge\ScopeRepository;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;
use League\OAuth2\Server\Entities\ScopeEntityInterface;

function mobileClient(): Client
{
    test()->artisan('dipcatch:mobile-client')->assertSuccessful();
    $client = Client::query()->where('name', MobileClientCommand::CLIENT_NAME)->sole();
    Config::set('dipcatch.mobile.oauth_client_id', $client->getKey());

    return $client;
}

/**
 * @param  array<string, string>  $overrides
 */
function mobileAuthorizeUrl(Client $client, array $overrides = []): string
{
    return '/oauth/authorize?' . http_build_query([
        'client_id' => $client->getKey(),
        'redirect_uri' => MobileClientCommand::REDIRECT_URI,
        'response_type' => 'code',
        'scope' => MobileScope::NAME,
        'state' => 'state-1',
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', str_repeat('v', 64), true)), '+/', '-_'), '='),
        'code_challenge_method' => 'S256',
        ...$overrides,
    ]);
}

/** Signs in as the app does, through the consent screen, and returns the access token. */
function mobileAccessToken(Client $client, User $user): string
{
    $consent = test()->actingAs($user)->get(mobileAuthorizeUrl($client))->assertOk();
    preg_match('/name="auth_token" value="([^"]+)"/', (string) $consent->getContent(), $authToken);

    $location = (string) test()->post(route('passport.authorizations.approve'), [
        'state' => 'state-1',
        'client_id' => $client->getKey(),
        'auth_token' => $authToken[1] ?? '',
    ])->headers->get('Location');

    parse_str((string) parse_url($location, PHP_URL_QUERY), $callback);
    expect($location)->toStartWith(MobileClientCommand::REDIRECT_URI . '?')
        ->and($callback['state'] ?? null)->toBe('state-1');

    $token = test()->post('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $client->getKey(),
        'redirect_uri' => MobileClientCommand::REDIRECT_URI,
        'code_verifier' => str_repeat('v', 64),
        'code' => $callback['code'] ?? '',
    ])->assertOk()->json('access_token');

    app('auth')->forgetGuards();

    return is_string($token) ? $token : throw new RuntimeException('No access token.');
}

test('the client command creates one public client and finds it again by the configured id', function (): void {
    $client = mobileClient();
    $client->forceFill(['redirect_uris' => ['https://old.example/']])->save();

    $this->artisan('dipcatch:mobile-client')->assertSuccessful();

    expect(Client::query()->count())->toBe(1)
        ->and($client->confidential())->toBeFalse()
        ->and($client->fresh()?->getAttribute('redirect_uris'))->toBe([MobileClientCommand::REDIRECT_URI]);
});

test('the unused-client prune keeps the app client', function (): void {
    $client = mobileClient();

    $this->travel(PruneUnusedOAuthClientsCommand::KEEP_DAYS + 1)->days();
    $this->artisan('dipcatch:prune-unused-oauth-clients')->assertSuccessful();

    expect($client->fresh())->not->toBeNull();
});

test('each client only gets its own scope', function (): void {
    $app = mobileClient();
    $this->artisan('dipcatch:extension-client', ['--redirect' => ['https://abc.chromiumapp.org/']])->assertSuccessful();
    $extension = Client::query()->whereKeyNot($app->getKey())->sole();
    Config::set('dipcatch.extension.oauth_client_id', $extension->getKey());
    $assistant = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('An assistant', ['https://assistant.example/callback'], confidential: false);

    $granted = static fn (Client $client): array => array_values(array_map(
        static fn (ScopeEntityInterface $scope): string => $scope->getIdentifier(),
        resolve(ScopeRepository::class)->finalizeScopes(
            [new Scope(MobileScope::NAME), new Scope(ExtensionScope::NAME), new Scope('mcp:use')],
            'authorization_code',
            resolve(BridgeClientRepository::class)->getClientEntity($client->id) ?? throw new RuntimeException('No such client.'),
        ),
    ));

    expect($granted($app))->toBe([MobileScope::NAME])
        ->and($granted($extension))->toBe([ExtensionScope::NAME])
        ->and($granted($assistant))->toBe(['mcp:use']);
});

test('the app signs in through the consent screen and its token reaches only the mobile api', function (): void {
    $token = mobileAccessToken(mobileClient(), User::factory()->create());

    $this->withToken($token)->getJson('/api/mobile/v1/me')->assertOk();
    $this->withToken($token)->getJson('/api/extension/v1/me')->assertForbidden();
    $this->withToken($token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertForbidden();
});

test('ending all access ends the app session', function (): void {
    $user = User::factory()->create();
    $token = mobileAccessToken(mobileClient(), $user);

    resolve(RevokeOAuthAccess::class)($user);

    $this->withToken($token)->getJson('/api/mobile/v1/me')
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');
});

test('signing out in the app ends its token', function (): void {
    $token = mobileAccessToken(mobileClient(), User::factory()->create());

    $this->withToken($token)->deleteJson('/api/mobile/v1/token')->assertNoContent();
    $this->app->make('auth')->forgetGuards();

    $this->withToken($token)->getJson('/api/mobile/v1/me')->assertUnauthorized();
});

test('signing out in the app forgets its phones once no other phone is signed in', function (): void {
    $user = User::factory()->create();
    $client = mobileClient();
    $first = mobileAccessToken($client, $user);
    $second = mobileAccessToken($client, $user);
    MobileDevice::factory()->for($user)->count(2)->create();
    $signOut = function (string $token): void {
        $this->withToken($token)->deleteJson('/api/mobile/v1/token')->assertNoContent();
        $this->app->make('auth')->forgetGuards();
    };

    $signOut($first);
    expect($user->mobileDevices()->count())->toBe(2);

    $signOut($second);
    expect($user->mobileDevices()->count())->toBe(0);
});

test('signing out in the browser extension leaves the phones alone', function (): void {
    mobileClient();
    $user = User::factory()->create();
    MobileDevice::factory()->for($user)->create();
    $this->artisan('dipcatch:extension-client', ['--redirect' => ['https://abc.chromiumapp.org/']])->assertSuccessful();
    $extension = Client::query()->whereKeyNot(OAuthClient::mobileClientId())->sole();
    $token = $extension->tokens()->forceCreate(['id' => str_repeat('b', 80), 'user_id' => $user->id, 'client_id' => $extension->id, 'scopes' => [ExtensionScope::NAME], 'revoked' => false, 'expires_at' => now()->addYear()]);
    $this->actingAs($user->withAccessToken(new AccessToken(['oauth_access_token_id' => $token->getKey(), 'oauth_client_id' => $extension->id, 'oauth_user_id' => $user->id, 'oauth_scopes' => [ExtensionScope::NAME]])), 'api');

    $this->deleteJson('/api/extension/v1/token')->assertNoContent();

    expect(Token::query()->findOrFail($token->getKey())->getAttribute('revoked'))->toBeTrue()
        ->and($user->mobileDevices()->count())->toBe(1);
});

test('the consent screen says what the app can do and where it goes', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(mobileAuthorizeUrl(mobileClient()))
        ->assertOk()
        ->assertSee('delete your account')
        ->assertSee('It will send you back to the DipCatch app.')
        ->assertDontSee('send you back to oauth');
});

test('an app sign-in always shows the consent screen, even with a live token', function (?string $prompt, bool $capitals): void {
    $client = mobileClient();
    $user = User::factory()->create();
    mobileAccessToken($client, $user);

    $overrides = [
        ...($prompt === null ? [] : ['prompt' => $prompt]),
        ...($capitals ? ['client_id' => strtoupper((string) $client->id)] : []),
    ];

    $this->actingAs($user)->get(mobileAuthorizeUrl($client, $overrides))
        ->assertOk()
        ->assertSeeHtml('name="auth_token"');
})->with([
    'no prompt' => [null, false],
    'prompt none' => ['none', false],
    // Passport's `map(trim(...))` strips a word's own position from it.
    'prompt none behind its position' => ['0none', false],
    'prompt none as the second word' => ['login 1none', false],
    'client id in capitals' => [null, true],
]);

test('the cookie of a signed-in browser opens no api that is meant for a token', function (): void {
    $user = User::factory()->create();
    $cookie = resolve(ApiTokenCookieFactory::class)->make($user->id, 'csrf-token');
    $request = $this->withCredentials()
        ->withCookie($cookie->getName(), (string) $cookie->getValue())
        ->withHeader('X-CSRF-TOKEN', 'csrf-token');

    // The cookie itself is good: `auth:api` alone accepts it.
    Route::get('/only-auth-api', static fn (): string => 'in')->middleware('auth:api');
    $request->getJson('/only-auth-api')->assertOk();
    $request->getJson('/api/extension/v1/me')->assertUnauthorized();
    $request->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertUnauthorized();
    $request->deleteJson('/api/mobile/v1/account', ['email' => $user->email])
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');

    expect($user->fresh())->not->toBeNull();
});

test('another client with a live token still skips the consent screen', function (): void {
    mobileClient();
    $user = User::factory()->create();
    $assistant = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('An assistant', ['https://assistant.example/callback'], confidential: false);
    $assistant->tokens()->forceCreate(['id' => str_repeat('a', 80), 'user_id' => $user->id, 'client_id' => $assistant->id, 'scopes' => ['mcp:use'], 'revoked' => false, 'expires_at' => now()->addYear()]);

    $this->actingAs($user)->get(mobileAuthorizeUrl($assistant, ['scope' => 'mcp:use', 'redirect_uri' => 'https://assistant.example/callback']))
        ->assertRedirectContains('https://assistant.example/callback?code=');
});

test('the sign-in pages link to the home page, except during a sign-in from the app', function (): void {
    $home = 'href="' . route('home') . '"';
    $this->get(route('login'))
        ->assertOk()
        ->assertSeeHtml($home);

    $this->get(mobileAuthorizeUrl(mobileClient()))->assertRedirect(route('login'));

    foreach (['login', 'register', 'password.request'] as $page) {
        $this->get(route($page))
            ->assertOk()
            ->assertDontSeeHtml($home);
    }
});

test('logging out on the verify-email page returns to the app sign-in', function (): void {
    $url = mobileAuthorizeUrl(mobileClient());
    $this->actingAs(User::factory()->unverified()->create())->get($url)->assertRedirect(route('verification.notice'));

    $this->get(route('verification.notice'))
        ->assertOk()
        ->assertSeeHtml('name="' . LogoutResponse::FIELD . '"');

    $this->post(route('logout'), [LogoutResponse::FIELD => url($url)])->assertRedirect(url($url));
    $this->get($url)->assertRedirect(route('login'));
});

test('logging out never follows another address', function (Closure $url): void {
    $this->actingAs(User::factory()->create())
        ->post(route('logout'), [LogoutResponse::FIELD => $url(mobileClient())])
        ->assertRedirect('/');
})->with([
    'another page' => [fn (Client $client): string => 'https://evil.example/?client_id=' . $client->id],
    'another client' => [fn (Client $client): string => url('/oauth/authorize?client_id=9d3f2b0a-0000-4000-8000-000000000000')],
    'an array' => [fn (Client $client): array => ['https://evil.example/']],
]);

test('logging out with the authorize path on another site stays on this site', function (): void {
    $client = mobileClient();

    $this->actingAs(User::factory()->create())
        ->post(route('logout'), [LogoutResponse::FIELD => 'https://evil.example/oauth/authorize?client_id=' . $client->id])
        ->assertRedirect(url('/oauth/authorize?client_id=' . $client->id));
});

test('no client counts as the app while none is configured', function (): void {
    $client = mobileClient();
    Config::set('dipcatch.mobile.oauth_client_id');

    expect(OAuthClient::query()->findOrFail($client->id)->isMobileApp())->toBeFalse();
    $this->get(mobileAuthorizeUrl($client))->assertRedirect(route('login'));
    $this->get(route('login'))
        ->assertSeeHtml('href="' . route('home') . '"');
    expect(Passport::hasScope(MobileScope::NAME))->toBeTrue();
});

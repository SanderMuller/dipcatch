<?php declare(strict_types=1);

use App\Console\Commands\ExtensionClientCommand;
use App\Console\Commands\PruneUnusedOAuthClientsCommand;
use App\Http\Extension\ExtensionScope;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Laravel\Passport\Bridge\ClientRepository as BridgeClientRepository;
use Laravel\Passport\Bridge\Scope;
use Laravel\Passport\Bridge\ScopeRepository;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use League\OAuth2\Server\Entities\ScopeEntityInterface;

test('the extension scope is registered next to the mcp scope', function (): void {
    expect(Passport::hasScope(ExtensionScope::NAME))->toBeTrue()
        ->and(Passport::hasScope('mcp:use'))->toBeTrue();
});

test('the client command creates one public client and updates it by configured id', function (): void {
    $this->artisan('dipcatch:extension-client', ['--redirect' => ['https://abc.chromiumapp.org/']])->assertSuccessful();

    $client = Client::query()->where('name', ExtensionClientCommand::CLIENT_NAME)->sole();

    expect($client->confidential())->toBeFalse()
        ->and($client->getAttribute('redirect_uris'))
        ->toBe(['https://abc.chromiumapp.org/']);

    Config::set('dipcatch.extension.oauth_client_id', $client->getKey());

    $this->artisan('dipcatch:extension-client', ['--redirect' => ['https://abc.chromiumapp.org/', 'https://def.extensions.allizom.org/']])->assertSuccessful();

    expect(Client::query()->where('name', ExtensionClientCommand::CLIENT_NAME)->count())->toBe(1)
        ->and($client->fresh()?->getAttribute('redirect_uris'))
        ->toBe(['https://abc.chromiumapp.org/', 'https://def.extensions.allizom.org/']);
});

test('the client command refuses a redirect that is not https', function (): void {
    $this->artisan('dipcatch:extension-client', ['--redirect' => ['http://abc.chromiumapp.org/']])->assertFailed();

    expect(Client::query()->count())->toBe(0);
});

test('the unused-client prune keeps the extension client', function (): void {
    $this->artisan('dipcatch:extension-client', ['--redirect' => ['https://abc.chromiumapp.org/']])->assertSuccessful();
    $client = Client::query()->sole();
    Config::set('dipcatch.extension.oauth_client_id', $client->getKey());

    $this->travel(PruneUnusedOAuthClientsCommand::KEEP_DAYS + 1)->days();
    $this->artisan('dipcatch:prune-unused-oauth-clients')->assertSuccessful();

    expect($client->fresh())->not->toBeNull();
});

test('the unused-client prune still runs when the configured extension client id is not a uuid', function (): void {
    $this->artisan('dipcatch:extension-client', ['--redirect' => ['https://abc.chromiumapp.org/']])->assertSuccessful();
    Config::set('dipcatch.extension.oauth_client_id', 'not-a-uuid');

    $this->travel(PruneUnusedOAuthClientsCommand::KEEP_DAYS + 1)->days();
    $this->artisan('dipcatch:prune-unused-oauth-clients')->assertSuccessful();

    expect(Client::query()->count())->toBe(0);
});

test('the authorise step refuses the extension client without a PKCE challenge', function (): void {
    $this->artisan('dipcatch:extension-client', ['--redirect' => ['https://abc.chromiumapp.org/']])->assertSuccessful();
    $client = Client::query()->sole();

    $query = [
        'client_id' => $client->getKey(),
        'redirect_uri' => 'https://abc.chromiumapp.org/',
        'response_type' => 'code',
        'scope' => ExtensionScope::NAME,
        'state' => 'xyz',
    ];

    $this->actingAs(User::factory()->create())
        ->get('/oauth/authorize?' . http_build_query($query))
        ->assertStatus(400);

    $this->actingAs(User::factory()->create())
        ->get('/oauth/authorize?' . http_build_query($query + [
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', str_repeat('v', 64), true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]))
        ->assertOk()
        ->assertSee(ExtensionScope::DESCRIPTION);
});

/**
 * @return list<string>
 */
function grantedScopes(Client $client): array
{
    $scopes = resolve(ScopeRepository::class)->finalizeScopes(
        [new Scope(ExtensionScope::NAME), new Scope('mcp:use')],
        'authorization_code',
        resolve(BridgeClientRepository::class)->getClientEntity($client->id) ?? throw new RuntimeException('No such client.'),
    );

    return array_values(array_map(static fn (ScopeEntityInterface $scope): string => $scope->getIdentifier(), $scopes));
}

test('only the extension client gets the extension scope, and nothing else', function (): void {
    $this->artisan('dipcatch:extension-client', ['--redirect' => ['https://abc.chromiumapp.org/']])->assertSuccessful();
    $extension = Client::query()->sole();
    Config::set('dipcatch.extension.oauth_client_id', $extension->getKey());
    $assistant = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient(
        'An assistant',
        ['https://assistant.example/callback'],
        confidential: false,
    );

    expect(grantedScopes($extension))->toBe([ExtensionScope::NAME])
        ->and(grantedScopes($assistant))->toBe(['mcp:use']);
});

test('the extension signs in through the consent screen and its token reaches the extension api', function (): void {
    $redirect = 'https://abc.chromiumapp.org/';
    $this->artisan('dipcatch:extension-client', ['--redirect' => [$redirect]])->assertSuccessful();
    $client = Client::query()->sole();
    Config::set('dipcatch.extension.oauth_client_id', $client->getKey());
    $verifier = str_repeat('v', 64);

    $consent = $this->actingAs(User::factory()->create())->get('/oauth/authorize?' . http_build_query([
        'client_id' => $client->getKey(),
        'redirect_uri' => $redirect,
        'response_type' => 'code',
        'scope' => ExtensionScope::NAME,
        'state' => 'state-1',
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        'code_challenge_method' => 'S256',
    ]))->assertOk();

    preg_match('/name="auth_token" value="([^"]+)"/', (string) $consent->getContent(), $authToken);

    $approved = $this->post(route('passport.authorizations.approve'), [
        'state' => 'state-1',
        'client_id' => $client->getKey(),
        'auth_token' => $authToken[1] ?? '',
    ]);

    parse_str((string) parse_url((string) $approved->headers->get('Location'), PHP_URL_QUERY), $callback);
    expect($approved->headers->get('Location'))->toStartWith($redirect)
        ->and($callback['state'] ?? null)->toBe('state-1');

    $token = $this->post('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $client->getKey(),
        'redirect_uri' => $redirect,
        'code_verifier' => $verifier,
        'code' => $callback['code'] ?? '',
    ])->assertOk()->json('access_token');

    expect($token)->toBeString();
    $this->app->make('auth')->forgetGuards();
    $this->withToken(is_string($token) ? $token : '')->getJson('/api/extension/v1/me')->assertOk();
});

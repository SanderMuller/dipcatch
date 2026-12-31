<?php declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Laravel\Passport\Client;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;

function connectToken(User $user, string $client = 'Claude'): Token
{
    $record = new Client();
    $record->id = (string) Str::uuid();
    $record->name = $client;
    $record->redirect_uris = ['https://example.test/callback'];
    $record->grant_types = ['authorization_code'];
    $record->revoked = false;
    $record->save();

    $token = Token::query()->forceCreate([
        'id' => (string) Str::uuid(),
        'user_id' => $user->getKey(),
        'client_id' => $record->getKey(),
        'scopes' => ['mcp:use'],
        'revoked' => false,
        'expires_at' => now()->addDay(),
    ]);

    RefreshToken::query()->forceCreate([
        'id' => (string) Str::uuid(),
        'access_token_id' => $token->getKey(),
        'revoked' => false,
        'expires_at' => now()->addMonth(),
    ]);

    return $token;
}

function tokenId(Token $token): string
{
    $key = $token->getKey();

    return is_scalar($key) ? (string) $key : '';
}

test('a user sees only their own connections', function (): void {
    $me = User::factory()->create();
    connectToken($me, 'Mine');
    connectToken(User::factory()->create(), 'Theirs');

    $this->actingAs($me);

    $this->get(route('app.connections'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('connections')
        ->has('connections', 1)
        ->where('connections.0.name', 'Mine'));
});

test('the endpoint address is shown so a connector can be set up', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(route('app.connections'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('connections')
        ->where('endpoint', url('/mcp')));
});

test('the page links to DipCatch in the directory of Claude', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(route('app.connections'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('connections')
        ->where('claudeUrl', 'https://claude.ai/directory/dipcatch'));
});

test('the ChatGPT install button stays hidden when no listing url is set', function (): void {
    config()->set('dipcatch.chatgpt_plugin_url');

    $this->actingAs(User::factory()->create());

    $this->get(route('app.connections'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('connections')
        ->where('chatgptUrl', null));
});

test('the ChatGPT install button stays hidden for a non-https or non-chatgpt url', function (string $url): void {
    config()->set('dipcatch.chatgpt_plugin_url', $url);

    $this->actingAs(User::factory()->create());

    $this->get(route('app.connections'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('connections')
        ->where('chatgptUrl', null));
})->with([
    'empty' => [''],
    'http chatgpt' => ['http://chatgpt.com/g/g-dipcatch'],
    'javascript scheme' => ['javascript:alert(1)'],
    'other host' => ['https://example.test/plugin'],
    'space in path' => ['https://chatgpt.com/foo bar'],
]);

test('the ChatGPT install button uses a valid chatgpt.com listing url', function (string $listing): void {
    config()->set('dipcatch.chatgpt_plugin_url', $listing);

    $this->actingAs(User::factory()->create());

    $this->get(route('app.connections'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('connections')
        ->where('chatgptUrl', $listing));
})->with([
    'apex' => ['https://chatgpt.com/g/g-dipcatch'],
    'subdomain' => ['https://chat.chatgpt.com/g/g-dipcatch'],
]);

test('disconnecting revokes the access token and its refresh token', function (): void {
    // Revoking only the access token leaves the refresh token able to mint a
    // new one, so the connection would silently return.
    $me = User::factory()->create();
    $token = connectToken($me);

    $this->actingAs($me);

    $this->from(route('app.connections'))->delete(route('app.connections.destroy', ['token' => tokenId($token)]))->assertRedirect(route('app.connections'));
    $this->get(route('app.connections'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->has('connections', 0));

    expect($token->fresh()?->revoked)->toBeTrue()
        ->and(RefreshToken::query()->where('access_token_id', $token->getKey())->first()?->revoked)->toBeTrue();
});

test('a user cannot revoke someone elses connection', function (): void {
    $theirs = connectToken(User::factory()->create());

    $this->actingAs(User::factory()->create());

    $this->delete(route('app.connections.destroy', ['token' => tokenId($theirs)]))->assertRedirect();

    expect($theirs->fresh()?->revoked)->toBeFalse();
});

test('a guest can neither see nor revoke connections', function (): void {
    $token = connectToken(User::factory()->create());

    $this->get(route('app.connections'))->assertRedirect(route('login'));
    $this->delete(route('app.connections.destroy', ['token' => tokenId($token)]))->assertRedirect(route('login'));

    expect($token->fresh()?->revoked)->toBeFalse();
});

test('disconnecting what is gone already changes nothing', function (string $id): void {
    $this->actingAs(User::factory()->create())
        ->delete(route('app.connections.destroy', ['token' => $id]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();
})->with(['unknown' => ['0f8fad5b-d9cb-469f-a165-70867728950e'], 'not an id' => ['1 OR 1=1']]);

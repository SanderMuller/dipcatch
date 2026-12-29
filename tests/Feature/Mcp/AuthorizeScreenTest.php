<?php declare(strict_types=1);

use App\Models\OAuthClient;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;

/**
 * The OAuth consent screen. It renders during a redirect from a client we do
 * not control, so nothing here can be checked by clicking around the app —
 * these are the assertions that stand in for that.
 */
function renderConsent(?string $state = 'the-client-state', ?string $clientId = null): string
{
    $client = new OAuthClient();
    $client->id = $clientId ?? (string) Str::uuid();
    $client->name = 'Claude';
    $client->redirect_uris = ['https://claude.ai/api/mcp/auth_callback'];
    $client->grant_types = ['authorization_code'];
    $client->revoked = false;
    $client->save();

    return view('mcp.authorize', [
        'client' => $client,
        'user' => User::factory()->create(['email' => 'reader@example.test']),
        'scopes' => [],
        'request' => new Request(['state' => $state]),
        'authToken' => 'auth-token-value',
    ])->render();
}

test('the consent screen echoes the client state back on both forms', function (): void {
    // A published Passport/MCP view hardcodes value="" here, dropping the
    // state the client sent. Claude sends one, and a client that verifies it
    // on callback would reject the round trip.
    $html = renderConsent();

    expect(substr_count($html, 'name="state" value="the-client-state"'))->toBe(2);
});

test('the consent screen names the client and the account being connected', function (): void {
    $html = renderConsent();

    expect($html)->toContain('Claude')
        ->and($html)->toContain('reader@example.test');
});

test('the consent screen offers both an approve and a deny path', function (): void {
    $html = renderConsent();

    expect($html)->toContain(route('passport.authorizations.approve'))
        ->and($html)->toContain(route('passport.authorizations.deny'))
        ->and($html)->toContain('DELETE');
});

test('the consent screen says an assistant can also change and delete what you track', function (): void {
    // Every MCP client gets the whole tool roster, delete_product included.
    expect(renderConsent())->toContain('see, add, change and delete the products, shops, alert prices and shopping list')
        ->not->toContain('read the products you track and add new ones');
});

test('the consent screen asks no more for the browser extension than it can do', function (): void {
    $id = (string) Str::uuid();
    Config::set('dipcatch.extension.oauth_client_id', $id);

    expect(renderConsent(clientId: $id))->toContain('read the products you track and add new ones')
        ->not->toContain('change and delete the products');
});

test('the consent screen carries the auth token and a CSRF field', function (): void {
    $html = renderConsent();

    expect(substr_count($html, 'auth-token-value'))->toBe(2)
        ->and(substr_count($html, 'name="_token"'))->toBe(2);
});

test('the consent screen uses colours this theme actually defines', function (): void {
    // The published view is written in shadcn utility names — bg-background,
    // text-foreground — which this project's Tailwind theme does not define,
    // so it renders black on black: present in the DOM, invisible to a human.
    $html = renderConsent();

    foreach (['bg-background', 'text-foreground', 'text-muted-foreground', 'bg-card'] as $undefined) {
        expect($html)->not->toContain($undefined);
    }

    expect($html)->toContain('text-zinc-900');
});

test('the consent screen is not indexable', function (): void {
    expect(renderConsent())->toContain('<meta name="robots" content="noindex">');
});

test('uses a third-party-safe session cookie for MCP authorization', function (): void {
    expect(config('session.partitioned'))->toBeTrue()
        ->and(config('session.secure'))->toBeTrue()
        ->and(config('session.same_site'))->toBe('none');
});

test('an unverified account is sent to verify its address before it can approve a client', function (): void {
    // Anyone can register someone else's address and sit on it unverified.
    // Approving a client from there would outlive the real owner's claim.
    $this->actingAs(User::factory()->unverified()->create());

    $this->get(route('passport.authorizations.authorize', ['client_id' => (string) Str::uuid(), 'response_type' => 'code']))
        ->assertRedirect(route('verification.notice'));

    $this->post(route('passport.authorizations.approve'))
        ->assertRedirect(route('verification.notice'));
});

test('a guest reaching the consent route is left to Passport, not sent to verify an address', function (): void {
    // Passport answers the unknown client itself. A redirect here would be
    // this app's check firing for someone with no account yet.
    $this->get(route('passport.authorizations.authorize', ['client_id' => (string) Str::uuid(), 'response_type' => 'code']))
        ->assertUnauthorized();
});

test('the consent screen names the host the code goes to, not the first one the client registered', function (): void {
    // Anyone can register a client with a trusted name,
    // a trusted first redirect URI and a second one of their own. The code
    // goes to whichever registered URI the request names.
    $clientId = $this->postJson('oauth/register', [
        'client_name' => 'Trusted',
        'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback', 'http://localhost:4100/cb'],
    ])->assertSuccessful()->json('client_id');

    $verifier = Str::random(64);
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

    $this->actingAs(User::factory()->create())
        ->get(route('passport.authorizations.authorize', [
            'client_id' => $clientId,
            'response_type' => 'code',
            'redirect_uri' => 'http://localhost:4100/cb',
            'scope' => 'mcp:use',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'state' => 'the-client-state',
        ]))
        ->assertOk()
        ->assertSee('It will send you back to localhost.')
        ->assertDontSee('claude.ai');
});

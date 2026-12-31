<?php declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Features;
use Laravel\Passkeys\Passkey;
use Symfony\Component\HttpFoundation\Response;

/*
 * The security page changes two-factor and passkeys through the routes of
 * Fortify and the passkeys package. Each asks for the password itself: a
 * session that did not confirm it lately gets nothing done and sees no secret.
 */

beforeEach(function (): void {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    Features::passkeys([
        'confirmPassword' => true,
    ]);
});

function ownerKey(User $owner): Passkey
{
    return $owner->passkeys()->create([
        'name' => 'Owner key',
        'credential_id' => 'owner-credential',
        'credential' => ['publicKey' => 'placeholder'],
    ]);
}

/** The version of the pages, which an Inertia visit sends along. */
function pageVersion(): string
{
    return (string) resolve(HandleInertiaRequests::class)->version(request());
}

/**
 * As the page sends it: an Inertia visit, or a script that asks for JSON.
 *
 * @return TestResponse<Response>
 */
function securityRequest(string $method, string $url, bool $json): TestResponse
{
    return $json
        ? test()->json($method, $url)
        : test()->call($method, $url, server: ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => pageVersion()]);
}

dataset('step-up routes', [
    'enable two-factor' => ['POST', 'two-factor.enable'],
    'confirm two-factor' => ['POST', 'two-factor.confirm'],
    'disable two-factor' => ['DELETE', 'two-factor.disable'],
    'QR code' => ['GET', 'two-factor.qr-code'],
    'setup key' => ['GET', 'two-factor.secret-key'],
    'recovery codes' => ['GET', 'two-factor.recovery-codes'],
    'new recovery codes' => ['POST', 'two-factor.regenerate-recovery-codes'],
    'passkey options' => ['GET', 'passkey.registration-options'],
    'new passkey' => ['POST', 'passkey.store'],
    'remove passkey' => ['DELETE', 'passkey.destroy'],
]);

test('a session that did not confirm the password changes nothing and sees no secret', function (string $method, string $route, ?int $confirmedSecondsAgo): void {
    // A distinctive value: the factory's 'secret' would match unrelated text.
    $secret = 'OWNERSECRETJ55R';
    $owner = User::factory()->withTwoFactor()->create([
        'two_factor_secret' => encrypt($secret),
        'two_factor_recovery_codes' => encrypt(json_encode(['owner-recovery-code'])),
    ]);
    $passkey = ownerKey($owner);
    $before = $owner->fresh()?->only(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']);
    $url = route($route, $route === 'passkey.destroy' ? $passkey : []);

    $this->actingAs($owner);

    if ($confirmedSecondsAgo !== null) {
        $this->withSession(['auth.password_confirmed_at' => now()->getTimestamp() - $confirmedSecondsAgo]);
    }

    $visit = securityRequest($method, $url, json: false)->assertRedirect(route('password.confirm'));
    $script = securityRequest($method, $url, json: true)->assertStatus(423);

    expect($visit->getContent() . $script->getContent())->not->toContain($secret)->not->toContain('owner-recovery-code')
        ->and($owner->fresh()?->only(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']))->toEqual($before);
    $this->assertModelExists($passkey);
})->with('step-up routes')->with([
    'never confirmed' => [null],
    'confirmed too long ago' => [10_801],
]);

test('an unconfirmed session cannot confirm a pending two factor setup', function (): void {
    fakeTotpProvider();
    $owner = User::factory()->create([
        'two_factor_secret' => encrypt('PENDINGSECRET'),
        'two_factor_confirmed_at' => null,
    ]);

    $this->actingAs($owner)->postJson(route('two-factor.confirm'), ['code' => '123456'])->assertStatus(423);

    expect($owner->fresh()?->two_factor_confirmed_at)->toBeNull();
});

// The control for the tests above: with a confirmed password the same requests work.
test('a confirmed session turns off two factor, deletes a passkey and gets new recovery codes', function (): void {
    $owner = User::factory()->withTwoFactor()->create();
    $codes = $owner->two_factor_recovery_codes;
    $passkey = ownerKey($owner);

    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => now()->getTimestamp()]);

    securityRequest('POST', route('two-factor.regenerate-recovery-codes'), json: true)->assertOk();
    expect($owner->fresh()?->two_factor_recovery_codes)->not->toBe($codes);

    // 303, so the browser opens the page again with a GET.
    $this->from(route('security.edit'));
    securityRequest('DELETE', route('two-factor.disable'), json: false)->assertStatus(303)->assertRedirect(route('security.edit'));
    expect($owner->fresh()?->two_factor_confirmed_at)->toBeNull();

    $this->from(route('security.edit'));
    securityRequest('DELETE', route('passkey.destroy', $passkey), json: false)->assertStatus(303)->assertRedirect(route('security.edit'));
    $this->assertModelMissing($passkey);
});

test('confirming the password from the security page comes back to it', function (): void {
    $this->actingAs(User::factory()->create());

    $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => pageVersion()]);

    $this->get(route('security.edit'))->assertRedirect(route('password.confirm'));
    $this->post(route('password.confirm.store'), ['password' => 'password'])->assertRedirect(route('security.edit'));
});

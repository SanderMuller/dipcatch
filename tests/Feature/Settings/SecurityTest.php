<?php declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Laravel\Fortify\Features;
use Laravel\Passkeys\Passkey;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    Features::passkeys([
        'confirmPassword' => true,
    ]);

    // The page asks for the password first, and its actions check it again.
    session()->put('auth.password_confirmed_at', Carbon::now()->getTimestamp());
});

test('security settings page can be rendered', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => Carbon::now()->getTimestamp()])
        ->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('settings/security')
            ->where('title', 'Security settings')
            ->where('twoFactor', ['enabled' => false, 'requiresConfirmation' => true])
            ->where('passkeys', []));
});

test('security settings page requires password confirmation when enabled', function (): void {
    $user = User::factory()->create();
    session()->forget('auth.password_confirmed_at');

    $response = $this->actingAs($user)
        ->get(route('security.edit'));

    $response->assertRedirect(route('password.confirm'));
});

test('security settings page renders without two factor when feature is disabled', function (): void {
    config()->set('fortify.features', []);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => Carbon::now()->getTimestamp()])
        ->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('settings/security')
            ->where('twoFactor', null)
            ->where('passkeys', null));
});

test('two factor authentication disabled when confirmation abandoned between requests', function (): void {
    $user = User::factory()->create();

    $user->forceFill([
        'two_factor_secret' => encrypt('test-secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['code1', 'code2'])),
        'two_factor_confirmed_at' => null,
    ])->save();

    $this->actingAs($user)
        ->get(route('security.edit'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('twoFactor.enabled', false));

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'two_factor_secret' => null,
        'two_factor_recovery_codes' => null,
    ]);
});

test('the refresh the layout sends every minute leaves a set-up in progress alone', function (): void {
    $user = User::factory()->create(['two_factor_secret' => encrypt('PENDINGSECRET'), 'two_factor_confirmed_at' => null]);

    $this->actingAs($user)
        ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'settings/security', 'X-Inertia-Partial-Data' => 'bell,shoppingMenu', 'X-Inertia-Version' => (string) resolve(HandleInertiaRequests::class)->version(request())])
        ->get(route('security.edit'))
        ->assertOk();

    expect($user->fresh()?->two_factor_secret)->not->toBeNull();
});

test('the setup key and the QR code come from their own requests, never with the page', function (): void {
    fakeTotpProvider('CMN5TSOG355MJ55R');
    $user = User::factory()->create();
    $this->actingAs($user);

    $enable = $this->postJson(route('two-factor.enable'))->assertOk();
    $page = $this->withHeaders(['X-Inertia-Partial-Component' => 'settings/security', 'X-Inertia' => 'true', 'X-Inertia-Partial-Data' => 'twoFactor', 'X-Inertia-Version' => (string) resolve(HandleInertiaRequests::class)->version(request())])->get(route('security.edit'))->assertOk();
    $this->flushHeaders();

    expect($enable->getContent() . $page->getContent())->not->toContain('CMN5TSOG355MJ55R')->not->toContain('<svg');

    $this->getJson(route('two-factor.secret-key'))->assertExactJson(['secretKey' => 'CMN5TSOG355MJ55R']);
    $this->getJson(route('two-factor.qr-code'))->assertOk()->assertJsonPath('svg', fn (string $svg): bool => str_starts_with($svg, '<svg'));
});

test('the browser encrypts the pages of the app and the settings in its history', function (string $page): void {
    $this->actingAs(User::factory()->create())
        ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) resolve(HandleInertiaRequests::class)->version(request())])
        ->get(route($page))
        ->assertOk()
        ->assertJsonPath('encryptHistory', true);
})->with(['app.dashboard', 'profile.edit']);

test('a two factor secret that is no text reports an error instead of a setup key', function (): void {
    Exceptions::fake();

    $user = User::factory()->create();

    $user->forceFill([
        'two_factor_secret' => encrypt(['invalid-secret']),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $this->actingAs($user);

    $this->getJson(route('two-factor.qr-code'))->assertServerError()->assertJsonMissingPath('svg');

    Exceptions::assertReported(ErrorException::class);
});

test('password can be updated', function (): void {
    $user = User::factory()->create([
        'password' => Hash::make('password'),
    ]);

    $this->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('security.password'), ['current_password' => 'password', 'password' => 'new-password', 'password_confirmation' => 'new-password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('security.edit'))
        ->assertInertiaFlash('toast', ['variant' => 'success', 'text' => 'Password updated.']);

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
});

test('correct password must be provided to update password', function (): void {
    $user = User::factory()->create([
        'password' => Hash::make('password'),
    ]);

    $this->actingAs($user)
        ->put(route('security.password'), ['current_password' => 'wrong-password', 'password' => 'new-password', 'password_confirmation' => 'new-password'])
        ->assertSessionHasErrors(['current_password' => __('validation.current_password')]);

    expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
});

test('a new password must be typed twice', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('security.password'), ['current_password' => 'password', 'password' => 'new-password', 'password_confirmation' => 'another-password'])
        ->assertSessionHasErrors('password');

    expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
});

test('security settings page lists only the authenticated users passkeys', function (): void {
    $user = User::factory()->create();
    createUserPasskey($user, 'MacBook Pro');
    createUserPasskey(User::factory()->create(), 'Other laptop');

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => Carbon::now()->getTimestamp()])
        ->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->has('passkeys', 1)
            ->where('passkeys.0.name', 'MacBook Pro')
            // What a page needs to show it, and not the credential.
            ->where('passkeys.0', fn (Collection $passkey): bool => $passkey->keys()->all() === ['id', 'name', 'authenticator', 'added', 'lastUsed']));
});

test('security settings page escapes passkey names', function (): void {
    $user = User::factory()->create();
    createUserPasskey($user, "<script>alert('xss')</script>");

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => Carbon::now()->getTimestamp()])
        ->get(route('security.edit'))->assertOk()->assertDontSeeHtml("<script>alert('xss')</script>");
});

test('passkeys are loaded newest first for the security page', function (): void {
    $user = User::factory()->create();
    $older = createUserPasskey($user, 'Old key');
    $older->forceFill(['created_at' => now()->subDay()])->save();
    $newer = createUserPasskey($user, 'New key');

    $this->actingAs($user)
        ->get(route('security.edit'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->has('passkeys', 2)
            ->where('passkeys.0.id', $newer->id)
            ->where('passkeys.0.name', 'New key')
            ->where('passkeys.1.id', $older->id));
});

test('removing a passkey leaves the users other passkeys in place', function (): void {
    $user = User::factory()->create();
    $keep = createUserPasskey($user, 'Keep this key');
    $remove = createUserPasskey($user, 'MacBook Pro');

    $this->actingAs($user);

    $this->delete(route('passkey.destroy', $remove));

    $this->assertModelMissing($remove);
    $this->assertModelExists($keep);
});

test('a user cannot remove another users passkey', function (): void {
    $otherPasskey = createUserPasskey(User::factory()->create(), 'Other key');

    $this->actingAs(User::factory()->create())
        ->delete(route('passkey.destroy', $otherPasskey))
        ->assertForbidden();

    $this->assertModelExists($otherPasskey);
});

test('passkey well known endpoints advertise the security page', function (): void {
    $this->get('/.well-known/passkey-endpoints')
        ->assertOk()
        ->assertJson([
            'enroll' => route('security.edit'),
            'manage' => route('security.edit'),
        ]);
});

function createUserPasskey(User $user, string $name): Passkey
{
    return $user->passkeys()->create([
        'name' => $name,
        'credential_id' => Str::random(40),
        'credential' => [],
    ]);
}

test('confirming a valid code turns two factor on', function (): void {
    fakeTotpProvider();
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->postJson(route('two-factor.enable'))->assertOk();
    // Not on yet: the person has to show a code first.
    expect($user->fresh()?->hasEnabledTwoFactorAuthentication())->toBeFalse();

    $this->postJson(route('two-factor.confirm'), ['code' => '123456'])->assertOk();

    $this->get(route('security.edit'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('twoFactor.enabled', true));
});

test('a wrong code leaves two factor off, keeps the set-up and says so', function (): void {
    fakeTotpProvider(codeIsValid: false);
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->postJson(route('two-factor.enable'))->assertOk();
    $this->postJson(route('two-factor.confirm'), ['code' => '000000'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.code.0', 'The provided two factor authentication code was invalid.');

    expect($user->fresh()?->hasEnabledTwoFactorAuthentication())->toBeFalse()
        ->and($user->fresh()?->two_factor_secret)->not->toBeNull();
});

test('disabling two factor turns the flag off and clears the secret', function (): void {
    $user = User::factory()->create()->forceFill([
        'two_factor_secret' => encrypt('CMN5TSOG355MJ55R'),
        'two_factor_recovery_codes' => encrypt(json_encode(['aaaa-bbbb'])),
        'two_factor_confirmed_at' => now(),
    ]);
    $user->save();

    $this->actingAs($user);

    $this->get(route('security.edit'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('twoFactor.enabled', true));
    $this->delete(route('two-factor.disable'));
    $this->get(route('security.edit'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('twoFactor.enabled', false));

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'two_factor_secret' => null,
        'two_factor_confirmed_at' => null,
    ]);
});

test('without confirmation mode enabling turns two factor on immediately', function (): void {
    // The path `beforeEach` hides. Fortify counts a secret as enabled here
    // without waiting for a confirmation.
    Features::twoFactorAuthentication([
        'confirm' => false,
        'confirmPassword' => true,
    ]);

    fakeTotpProvider();
    $this->actingAs(User::factory()->create());

    $this->postJson(route('two-factor.enable'))->assertOk();

    $this->get(route('security.edit'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('twoFactor', ['enabled' => true, 'requiresConfirmation' => false]));
});

test('an unverified account cannot add a passkey or two factor', function (string $method, string $route): void {
    // A squatter on someone else's address would keep the credential after the
    // real owner claims the account.
    $this->actingAs(User::factory()->unverified()->create())
        ->withSession(['auth.password_confirmed_at' => Carbon::now()->getTimestamp()])
        ->call($method, route($route))
        ->assertRedirect(route('verification.notice'));
})->with([
    'passkey options' => ['GET', 'passkey.registration-options'],
    'passkey store' => ['POST', 'passkey.store'],
    'two factor enable' => ['POST', 'two-factor.enable'],
    'two factor confirm' => ['POST', 'two-factor.confirm'],
    'recovery codes' => ['POST', 'two-factor.regenerate-recovery-codes'],
]);

test('a verified account still reaches two factor setup', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => Carbon::now()->getTimestamp()])
        ->post(route('two-factor.enable'));

    expect($user->fresh()?->two_factor_secret)->not->toBeNull();
});

test('a script asking for passkey options on an unverified account gets a 403, not a page', function (): void {
    $this->actingAs(User::factory()->unverified()->create())
        ->withSession(['auth.password_confirmed_at' => Carbon::now()->getTimestamp()])
        ->getJson(route('passkey.registration-options'))
        ->assertForbidden();
});

test('livewire re-checks the verified address on every update of a verified page', function (): void {
    // Two-factor setup runs through Livewire updates, not Fortify's routes, so
    // the route check does not see it. A snapshot replayed by an unverified
    // account must meet the same middleware as the page load.
    expect(Livewire::getPersistentMiddleware())->toContain(EnsureEmailIsVerified::class);
});

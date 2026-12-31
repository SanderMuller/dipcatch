<?php declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Fortify\Features;

beforeEach(function (): void {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $this->withSession(['auth.password_confirmed_at' => now()->getTimestamp()]);
});

test('recovery codes come from their own request, never with the page', function (): void {
    $user = User::factory()->create();

    $user->forceFill([
        'two_factor_secret' => encrypt('CMN5TSOG355MJ55R'),
        'two_factor_recovery_codes' => encrypt(json_encode(['first-code', 'second-code'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $this->actingAs($user);

    $this->get(route('security.edit'))->assertOk()->assertDontSee('first-code');
    $this->getJson(route('two-factor.recovery-codes'))->assertExactJson(['first-code', 'second-code']);
});

test('invalid recovery code type reports an error', function (): void {
    Exceptions::fake();

    $user = User::factory()->create();

    $user->forceFill([
        'two_factor_secret' => encrypt('CMN5TSOG355MJ55R'),
        'two_factor_recovery_codes' => encrypt(['invalid-code']),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $this->actingAs($user)
        ->getJson(route('two-factor.recovery-codes'))
        ->assertServerError();

    Exceptions::assertReported(TypeError::class);
});

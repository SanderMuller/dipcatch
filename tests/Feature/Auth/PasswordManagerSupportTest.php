<?php declare(strict_types=1);

use App\Models\Invitation;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

// What the forms do with these is in resources/js/pages/auth/passwordManagers.test.tsx,
// and the search field of the command palette is in CommandPalette.test.tsx.

test('the invitation page names the invited address', function (): void {
    $invitation = Invitation::factory()->create([
        'email' => 'invitee@dipcatch.test',
    ]);

    $this->get(route('invitation.show', ['token' => $invitation->token]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('auth/invitation')
            ->where('email', 'invitee@dipcatch.test')
            ->where('token', $invitation->token));
});

test('the password reset page has the address and the token of the link', function (): void {
    $this->get(route('password.reset', ['token' => 'test-token', 'email' => 'member@dipcatch.test']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('auth/reset-password')
            ->where('email', 'member@dipcatch.test')
            ->where('token', 'test-token'));
});

test('the pages that ask for the password name the signed-in account', function (string $page): void {
    $user = User::factory()->create(['email' => 'member@dipcatch.test']);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->get(route($page))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $inertia): AssertableInertia => $inertia->where('auth.user.email', 'member@dipcatch.test'));
})->with(['password.confirm', 'security.edit', 'profile.edit']);

test('the two-factor challenge names the account that is signing in', function (): void {
    $user = User::factory()->withTwoFactor()->create([
        'email' => 'member@dipcatch.test',
    ]);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->get(route('two-factor.login'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('auth/two-factor-challenge')
            ->where('email', 'member@dipcatch.test')
            // Not signed in yet, so nothing else about the account.
            ->where('auth.user', null));
});

<?php declare(strict_types=1);

use App\Models\Product;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;

/** The link in the verification mail. */
function emailVerificationLink(User $user): string
{
    return (new VerifyEmail())->toMail($user)->actionUrl ?? '';
}

it('sends a new account to the dashboard, not to a product of another account', function (): void {
    $product = Product::factory()->create();
    // Opened while signed out, so the login page remembers it.
    $this->get(route('app.products.show', $product))->assertRedirect(route('login'));

    $this->post(route('register.store'), [
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect(route('app.dashboard'));
    // Not verified yet, so this ends on the "check your mail" page.
    $this->get(route('app.dashboard'))->assertRedirect(route('verification.notice'));

    $this->get(emailVerificationLink(User::query()->where('email', 'jane@example.com')->sole()))
        ->assertRedirect(route('app.dashboard'));
});

it('forgets a product of another account opened before the address was verified', function (): void {
    $user = User::factory()->unverified()->create();
    $this->actingAs($user)
        ->get(route('app.products.show', Product::factory()->create()))
        ->assertRedirect(route('verification.notice'));

    $this->get(emailVerificationLink($user))->assertRedirect(route('app.dashboard', ['verified' => 1]));
});

it('still returns the owner to the product they opened', function (): void {
    $user = User::factory()->create();
    $product = Product::factory()->for($user)->create();
    $this->get(route('app.products.edit', $product))->assertRedirect(route('login'));

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('app.products.edit', $product));
});

it('keeps an intended page that is not about one product', function (): void {
    $user = User::factory()->create();
    $this->get(route('app.products.create', ['mode' => 'manual']))->assertRedirect(route('login'));

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('app.products.create', ['mode' => 'manual']));
});

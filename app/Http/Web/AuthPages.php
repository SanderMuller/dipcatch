<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Billing\Entitlements;
use App\Billing\Plan;
use App\Enums\SocialProvider;
use App\Http\Mobile\AppSignIn;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;

/**
 * The pages for signing in and up. Only the registration page is for search
 * engines.
 */
final class AuthPages
{
    public static function login(): Response
    {
        // A session can end without the sign-out button. "Back" from here must not show its pages.
        Inertia::clearHistory();

        return self::render('login', __('Sign in to DipCatch'), [
            'providers' => self::providers(),
            'passkeys' => Features::canManagePasskeys(),
            'canResetPassword' => Route::has('password.request'),
            'canRegister' => Route::has('register'),
        ]);
    }

    public static function register(): Response
    {
        return self::render('register', __('Create a free DipCatch account'), [
            'providers' => self::providers(),
        ], [
            'description' => __('Track your first :count products for free across Dutch supermarkets and webshops. No card, no extension.', ['count' => Entitlements::of(Plan::Free)->maxProducts()]),
            'canonical' => route('register'),
        ]);
    }

    public static function forgotPassword(): Response
    {
        return self::render('forgot-password', __('Forgot password'));
    }

    public static function resetPassword(Request $request): Response
    {
        $email = $request->query->all()['email'] ?? null;
        $token = $request->route('token');

        return self::render('reset-password', __('Reset password'), [
            'token' => is_string($token) ? $token : '',
            'email' => is_string($email) ? $email : '',
        ]);
    }

    public static function confirmPassword(): Response
    {
        return self::render('confirm-password', __('Confirm password'), [
            'passkeys' => Features::canManagePasskeys(),
        ]);
    }

    public static function verifyEmail(): Response
    {
        return self::render('verify-email', __('Confirm your email address'), [
            // Signing out drops the session, and with it the way back to a sign-in from the app.
            'appSignIn' => AppSignIn::pendingUrl(),
        ]);
    }

    public static function twoFactorChallenge(Request $request): Response
    {
        $userId = $request->session()->get('login.id');
        $email = is_int($userId) || is_string($userId) ? User::query()->whereKey($userId)->value('email') : null;

        return self::render('two-factor-challenge', __('Two-factor authentication'), [
            'email' => is_string($email) ? $email : '',
        ]);
    }

    public static function invitation(Invitation $invitation): Response
    {
        return self::render('invitation', __('Accept your invitation'), [
            'token' => $invitation->token,
            'email' => $invitation->email,
        ]);
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  array<string, string>  $head  For `partials.head`.
     */
    private static function render(string $page, string $title, array $props = [], array $head = ['robots' => 'noindex']): Response
    {
        return Inertia::render("auth/{$page}", [
            'title' => $title,
            'status' => session('status'),
            'linkHome' => AppSignIn::pendingUrl() === null,
            ...$props,
        ])->withViewData($head);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function providers(): array
    {
        return array_map(static fn (SocialProvider $provider): array => [
            'value' => $provider->value,
            'label' => $provider->label(),
        ], SocialProvider::configured());
    }
}

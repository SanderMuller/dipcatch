<?php declare(strict_types=1);

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\PasswordGuesses;
use App\Actions\Fortify\ResetUserPassword;
use App\Http\Mobile\LogoutResponse;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Fortify;

final class FortifyServiceProvider extends ServiceProvider
{
    public const int LOGINS_PER_ACCOUNT_PER_HOUR = 20;

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LogoutResponseContract::class, LogoutResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (): Factory|View => view('livewire.auth.login'));
        Fortify::verifyEmailView(fn (): Factory|View => view('livewire.auth.verify-email'));
        Fortify::twoFactorChallengeView(function (Request $request): Factory|View {
            $userId = $request->session()->get('login.id');
            $email = '';

            if (is_int($userId) || is_string($userId)) {
                $challengedEmail = User::query()->whereKey($userId)->value('email');
                $email = is_string($challengedEmail) ? $challengedEmail : '';
            }

            return view('livewire.auth.two-factor-challenge', [
                'email' => $email,
            ]);
        });
        Fortify::confirmPasswordView(fn (): Factory|View => view('livewire.auth.confirm-password'));

        // The confirm page counts wrong guesses with the settings forms.
        Fortify::confirmPasswordsUsing(static function (User $user, ?string $password): bool {
            $guesses = app(PasswordGuesses::class);
            $lockedFor = $guesses->lockedFor($user);

            if ($lockedFor !== null) {
                throw ValidationException::withMessages(['password' => PasswordGuesses::lockedMessage($lockedFor)]);
            }

            return $guesses->check($user, (string) $password);
        });
        Fortify::registerView(fn (): Factory|View => view('livewire.auth.register'));
        Fortify::resetPasswordView(fn (): Factory|View => view('livewire.auth.reset-password'));
        Fortify::requestPasswordResetLinkView(fn (): Factory|View => view('livewire.auth.forgot-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request): array {
            $email = Str::transliterate(Str::lower($request->string(Fortify::username())->toString()));

            return [
                Limit::perMinute(5)->by($email . '|' . $request->ip()),
                // Per account from any address, so guesses spread over many
                // addresses run out too. Wide, because anyone who knows the
                // address can spend it; the reset link still works.
                Limit::perHour(self::LOGINS_PER_ACCOUNT_PER_HOUR)->by('login-account:' . $email)->response(
                    static fn (): RedirectResponse => back()->withInput($request->only(Fortify::username()))->withErrors([
                        Fortify::username() => __('Too many sign-in attempts for this account. Try again later, or reset your password.'),
                    ]),
                ),
            ];
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->string('credential.id')->toString();

            return Limit::perMinute(10)->by(
                (($credentialId !== '') ? $credentialId : $request->session()->getId()) . '|' . $request->ip(),
            );
        });

        // Per IP. Both ends of the OAuth flow sit behind this: the redirect
        // is cheap, but the callback verifies a token and can create an
        // account, and neither has a username to key on. 20/min leaves room
        // for a household behind one address and a few retries.
        RateLimiter::for('social-login', function (Request $request) {
            return Limit::perMinute(20)->by($request->ip() ?? 'unknown');
        });

        // Sending the verification link again, and following it. Fortify's
        // default is 6 a minute with no longer window, so an account that
        // names someone else's address could mail them without end. The
        // route name keeps a click on the link out of the sending count.
        RateLimiter::for('verification', function (Request $request) {
            $user = $request->user();
            $key = $user instanceof User ? 'user:' . $user->id : 'ip:' . $request->ip();

            return Limit::perHour(6)->by($request->route()?->getName() . ':' . $key);
        });

        RateLimiter::for('invitation', function (Request $request) {
            return Limit::perMinute(30)->by($request->ip() ?? 'unknown');
        });

        // Per-user budget for the browser timezone auto-detect POST. The JS
        // fires once per page load until timezone_detected_at is stamped,
        // so 30/min is generous for normal use and bounds a tab-storm. The
        // route this limiter serves is auth+verified, so $request->user()
        // is always set when the limiter callback runs.
        RateLimiter::for('auto-detect-timezone', function (Request $request) {
            $user = $request->user();
            assert($user instanceof User);

            return Limit::perMinute(30)->by($user->id);
        });

        // Per-IP budget for the public product share page. Bounded to
        // protect against scraping the unguessable-slug URL space; 120/min
        // is well above legitimate viewing patterns (chat unfurl + a few
        // refreshes) but low enough to bite a crawler. Public route — no
        // user to key on, IP is the only signal.
        RateLimiter::for('public-product', function (Request $request) {
            return Limit::perMinute(120)->by($request->ip() ?? 'unknown');
        });
    }
}

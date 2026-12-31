<?php declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Actions\Users\DeleteUser;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Settings\Concerns\RendersSettings;
use App\Http\Requests\Settings\ConfirmPasswordRequest;
use App\Http\Requests\Settings\UpdateProfileRequest;
use App\Http\Web\Toast;
use App\Services\ShopDiscovery\ShoppersCountry;
use App\Support\IanaTimezones;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** The name and address of the account, and its end. */
final class ProfileController extends Controller
{
    use ReadsOwnAccount;
    use RendersSettings;

    public function edit(Request $request): Response
    {
        $user = $this->user($request);
        $countries = ShoppersCountry::options();

        return $this->settingsPage('profile', __('Profile settings'), [
            'emailVerified' => $user->hasVerifiedEmail(),
            'regional' => [
                'timezone' => filled($user->timezone) ? $user->timezone : 'Europe/Amsterdam',
                // The country discovery uses now, the timezone's until one is saved.
                'country' => ShoppersCountry::of($user),
                'default_currency' => filled($user->default_currency) ? $user->default_currency : 'EUR',
            ],
            'timezones' => IanaTimezones::identifiers(),
            'countries' => array_map(
                static fn (string $code, string $name): array => ['value' => $code, 'label' => $name],
                array_keys($countries),
                array_values($countries),
            ),
            'usageTracking' => $user->allowsUsageTracking(),
        ]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $user = $this->user($request);
        $user->name = $request->safe()->string('name')->toString();

        // An unchanged address is not written back, so a row the lower-case
        // backfill had to skip can still save its name.
        if ($request->changesEmail()) {
            $user->email = $request->safe()->string('email')->toString();
            $user->email_verified_at = null;
        }

        $user->save();

        Toast::success(__('Profile updated.'));

        return back();
    }

    public function destroy(ConfirmPasswordRequest $request, DeleteUser $delete): RedirectResponse
    {
        $user = $this->user($request);

        // Deleted before the logout: a Stripe failure must leave the account
        // signed in with the error on screen, not signed out and still here.
        try {
            $delete($user, $user);
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'password' => __('Your account could not be deleted right now. Please try again in a moment.'),
            ]);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        return redirect('/');
    }
}

<?php declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Actions\Users\SignOutEverywhere;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Settings\Concerns\RendersSettings;
use App\Http\Requests\Settings\ConfirmPasswordRequest;
use App\Http\Requests\Settings\UpdatePasswordRequest;
use App\Http\Web\Toast;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;
use Inertia\Support\Header;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Passkey;

/**
 * The password, two-factor authentication and passkeys. Two-factor and
 * passkeys change through the routes of Fortify and the passkeys package,
 * which ask for the password again themselves.
 *
 * The two-factor secret, its QR code and the backup codes are never props:
 * the browser keeps props in its history. The page asks those routes for them
 * at the moment it shows them.
 */
final class SecurityController extends Controller
{
    use ReadsOwnAccount;
    use RendersSettings;

    public function edit(Request $request, DisableTwoFactorAuthentication $disableTwoFactor): Response
    {
        $user = $this->user($request);
        $canManageTwoFactor = Features::canManageTwoFactorAuthentication();

        // Opening the page drops a set-up that was never finished. A partial
        // reload does not open it: the layout sends one every minute, also
        // while the person is typing the first code.
        if ($canManageTwoFactor
            && ! $request->headers->has(Header::PARTIAL_COMPONENT)
            && Fortify::confirmsTwoFactorAuthentication()
            && $user->two_factor_confirmed_at === null) {
            $disableTwoFactor($user);
        }

        return $this->settingsPage('security', __('Security settings'), [
            'twoFactor' => $canManageTwoFactor ? [
                'enabled' => $user->hasEnabledTwoFactorAuthentication(),
                'requiresConfirmation' => Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm'),
            ] : null,
            'passkeys' => Features::canManagePasskeys() ? $this->passkeys($user) : null,
        ]);
    }

    public function updatePassword(UpdatePasswordRequest $request): RedirectResponse
    {
        $this->user($request)->update(['password' => $request->safe()->string('password')->toString()]);

        Toast::success(__('Password updated.'));

        return back();
    }

    public function signOutEverywhere(ConfirmPasswordRequest $request, SignOutEverywhere $signOutEverywhere): RedirectResponse
    {
        $signOutEverywhere($request->safe()->string('password')->toString());

        Toast::success(__('Signed out of every other browser. If you use Claude or ChatGPT with DipCatch, connect them again.'));

        return back();
    }

    /**
     * @return list<array{id: int, name: string, authenticator: string|null, added: string, lastUsed: string|null}>
     */
    private function passkeys(User $user): array
    {
        return array_values($user->passkeys()
            ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
            ->latest()
            ->get()
            ->map(static fn (Passkey $passkey): array => [
                'id' => $passkey->id,
                'name' => $passkey->name,
                'authenticator' => $passkey->authenticator,
                'added' => $passkey->created_at?->diffForHumans() ?? '',
                'lastUsed' => $passkey->last_used_at?->diffForHumans(),
            ])
            ->all());
    }
}

<?php declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Web\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** Sends the verification link again from the profile page. */
final class EmailVerificationController extends Controller
{
    use ReadsOwnAccount;

    public const int RESENDS_PER_HOUR = 5;

    public function __invoke(Request $request): RedirectResponse
    {
        $user = $this->user($request);

        if ($user->hasVerifiedEmail()) {
            return redirect()->intended('/app');
        }

        $sent = RateLimiter::attempt(
            'verification-resend:' . $user->id,
            self::RESENDS_PER_HOUR,
            static fn () => $user->sendEmailVerificationNotification(),
            3600,
        );

        if ($sent === false) {
            Toast::danger(__('You asked for several links recently. Please wait before you ask again.'));
        } else {
            Toast::info(__('We sent a new link to your email address.'));
        }

        return back();
    }
}

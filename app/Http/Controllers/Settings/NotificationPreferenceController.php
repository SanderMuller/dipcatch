<?php declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Settings\Concerns\RendersSettings;
use App\Http\Requests\Settings\UpdateNotificationPreferencesRequest;
use App\Http\Web\Toast;
use App\Notifications\TestNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Response;

/**
 * How a person hears about a price drop.
 *
 * `notify_via_filament` keeps its name deliberately. It reads as
 * Filament-specific but is internal, the label users see already says "in-app",
 * and renaming it means a migration over a column holding live preferences.
 */
final class NotificationPreferenceController extends Controller
{
    use ReadsOwnAccount;
    use RendersSettings;

    public const int TESTS_PER_HOUR = 5;

    public function edit(Request $request): Response
    {
        $user = $this->user($request);
        $vapidKey = Config::get('webpush.vapid.public_key');

        return $this->settingsPage('notifications', __('Notification settings'), [
            'preferences' => [
                'notify_via_email' => (bool) $user->notify_via_email,
                'notify_via_filament' => (bool) $user->notify_via_filament,
                'notify_via_push' => (bool) $user->notify_via_push,
            ],
            'vapidPublicKey' => is_string($vapidKey) ? $vapidKey : '',
        ]);
    }

    public function update(UpdateNotificationPreferencesRequest $request): RedirectResponse
    {
        $this->user($request)->forceFill([
            'notify_via_email' => $request->safe()->boolean('notify_via_email'),
            'notify_via_filament' => $request->safe()->boolean('notify_via_filament'),
            'notify_via_push' => $request->safe()->boolean('notify_via_push'),
        ])->save();

        Toast::success(__('Saved.'));

        return back();
    }

    /**
     * Proves the channels actually deliver, which a saved toggle does not.
     */
    public function test(Request $request): RedirectResponse
    {
        $user = $this->user($request);

        $sent = RateLimiter::attempt(
            'notification-test:' . $user->id,
            self::TESTS_PER_HOUR,
            static fn () => $user->notify(new TestNotification()),
            3600,
        );

        if ($sent === false) {
            Toast::danger(__('You sent several tests recently. Please wait before you send another.'));
        } else {
            Toast::success(__('Test notification sent.'));
        }

        return back();
    }
}

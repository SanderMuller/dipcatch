<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Marks alerts in the bell as read: one of them, or all.
 */
final class AlertReadController extends Controller
{
    use ReadsOwnAccount;

    /**
     * No page in the answer when the click also opens the product. An alert
     * without a link stays in the bell, which is drawn again.
     */
    public function store(Request $request, string $notification): Response|RedirectResponse
    {
        abort_unless(Str::isUuid($notification), 404);

        $this->user($request)
            ->unreadNotifications()
            ->whereKey($notification)
            ->update(['read_at' => now()]);

        return $request->inertia() ? back() : response()->noContent();
    }

    public function all(Request $request): RedirectResponse
    {
        $this->user($request)->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }
}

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

    /** No page in the answer: the click also opens the product. */
    public function store(Request $request, string $notification): Response
    {
        abort_unless(Str::isUuid($notification), 404);

        $this->user($request)
            ->unreadNotifications()
            ->whereKey($notification)
            ->update(['read_at' => now()]);

        return response()->noContent();
    }

    public function all(Request $request): RedirectResponse
    {
        $this->user($request)->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }
}

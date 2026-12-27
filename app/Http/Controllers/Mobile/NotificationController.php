<?php declare(strict_types=1);

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Mobile\MobileNotificationPresenter;
use App\Http\Requests\Mobile\ReadNotificationsRequest;
use App\Models\User;
use App\Support\NotificationPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/** The alerts the account keeps, the same rows as the bell on the website. */
final class NotificationController extends Controller
{
    private const int LIMIT = 50;

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $notifications = $user->notifications()->limit(self::LIMIT)->get();
        $products = NotificationPresenter::productsFor($user, $notifications);

        return response()->json([
            'unread_count' => $user->unreadNotifications()->count(),
            'notifications' => $notifications->map(static fn (DatabaseNotification $notification): array => MobileNotificationPresenter::present(
                $notification,
                $products->get(NotificationPresenter::productId($notification)),
            ))->values(),
        ]);
    }

    public function read(ReadNotificationsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $ids = $request->ids();
        $unread = $user->unreadNotifications();

        if ($ids !== null) {
            $unread->whereIn('id', $ids);
        }

        $unread->update(['read_at' => now()]);

        return response()->json(['unread_count' => $user->unreadNotifications()->count()]);
    }
}

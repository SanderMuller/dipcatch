<?php declare(strict_types=1);

namespace App\Http\Mobile;

use App\Models\Product;
use App\Support\NotificationPresenter;
use Illuminate\Notifications\DatabaseNotification;

/**
 * One alert on the app's Alerts screen. As in `MobilePresenter`, a field may
 * be added but never renamed, removed or given another meaning.
 */
final class MobileNotificationPresenter
{
    /**
     * An alert says a price, or for anything that is not about a product a
     * body. `detail_text` holds the rest of the alert, one thing per line.
     *
     * @param  ?Product  $product  The account's own product the alert is about, while it exists.
     * @return array<string, mixed>
     */
    public static function present(DatabaseNotification $notification, ?Product $product): array
    {
        $row = NotificationPresenter::present($notification);
        $lead = $row['leadsWithUnit'] ? $row['unitFigure'] : $row['pack'];
        $beside = $row['leadsWithUnit'] ? $row['pack'] : $row['unitFigure'];

        $lines = array_filter([
            implode(' · ', array_filter([$row['host'], $beside])),
            $row['change'],
            $row['target'],
            $row['betterValue'],
            $row['bundleLabel'],
            $row['alsoCheck'],
        ]);

        return [
            'id' => $notification->id,
            'title' => $row['title'],
            'body' => $row['body'],
            'price_text' => $lead,
            'detail_text' => $lines === [] ? null : implode("\n", $lines),
            'product_id' => $product?->id,
            'image_url' => $product?->safeImageUrl(),
            'unread' => $notification->read_at === null,
            'at' => $notification->created_at?->toIso8601ZuluString(),
        ];
    }
}

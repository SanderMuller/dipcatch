<?php declare(strict_types=1);

namespace App\Http\Mobile;

use App\Billing\HistoryWindow;
use App\Models\User;

/**
 * The shapes the DipCatch app reads. Installed versions keep reading them, so
 * a field may be added but never renamed, removed or given another meaning.
 */
final class MobilePresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function account(User $user): array
    {
        $entitlements = $user->entitlements();

        return [
            'name' => $user->name,
            'email' => $user->email,
            'timezone' => $user->timezone,
            'plan' => $user->plan()->value,
            'store_alerts' => $user->notify_via_filament,
            'limits' => [
                'products_used' => $user->products()->count(),
                'products_max' => $entitlements->maxProducts(),
                'shops_per_product' => $entitlements->maxShopsPerProduct(),
            ],
            'history_ranges' => self::historyRanges($entitlements->historyDays()),
        ];
    }

    /**
     * Every range, with the ones the plan does not include marked.
     *
     * @return list<array{key: string, label: string, available: bool}>
     */
    private static function historyRanges(?int $maxDays): array
    {
        $available = HistoryWindow::filters($maxDays);
        $ranges = [];

        foreach (HistoryWindow::filters(maxDays: null) as $key => $label) {
            $ranges[] = [
                'key' => (string) $key,
                'label' => (string) __($label),
                'available' => array_key_exists($key, $available),
            ];
        }

        return $ranges;
    }
}

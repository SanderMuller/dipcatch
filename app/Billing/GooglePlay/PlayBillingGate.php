<?php declare(strict_types=1);

namespace App\Billing\GooglePlay;

use App\Billing\BillingGate;
use App\Models\User;
use Illuminate\Support\Facades\Config;

/**
 * Whether DipCatch talks to Google Play about purchases, and to whom the app
 * may offer one. Two questions on purpose: closing the sale must not stop a
 * purchase somebody already paid for from being confirmed and synced.
 */
final class PlayBillingGate
{
    public static function isConfigured(): bool
    {
        return array_all(
            ['android.package_name', 'android.play_billing.service_account', 'android.play_billing.product'],
            static fn (string $key): bool => filled(Config::get($key)),
        );
    }

    /** Testers can buy before the sale opens: Google charges its licence testers nothing. */
    public static function isOpenFor(User $user): bool
    {
        if (! self::isConfigured() || ! BillingGate::isOpen()) {
            return false;
        }

        return Config::boolean('android.play_billing.enabled')
            || in_array((string) $user->id, Config::array('android.play_billing.tester_ids'), strict: true);
    }
}

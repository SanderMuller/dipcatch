<?php declare(strict_types=1);

namespace App\Billing\GooglePlay;

use App\Models\PlaySubscription;
use App\Models\User;
use Illuminate\Support\Str;

/** Finds the account a purchase is for, from what Google knows about it. */
final class PlayPurchaseOwner
{
    /**
     * The account the app named at this purchase comes first. A purchase made
     * in Google Play itself names none, but points at the one it follows.
     */
    public static function of(PlayPurchase $purchase): ?User
    {
        return self::byAccountId($purchase->accountId)
            ?? self::byToken($purchase->linkedPurchaseToken)
            ?? self::byToken($purchase->expiredPurchaseToken)
            ?? self::byAccountId($purchase->expiredAccountId);
    }

    private static function byToken(?string $token): ?User
    {
        return $token === null ? null : PlaySubscription::query()->with('user')->firstWhere('purchase_token', $token)?->user;
    }

    private static function byAccountId(?string $accountId): ?User
    {
        // Postgres raises an error on a malformed uuid.
        return Str::isUuid($accountId) ? User::query()->firstWhere('play_account_id', $accountId) : null;
    }
}

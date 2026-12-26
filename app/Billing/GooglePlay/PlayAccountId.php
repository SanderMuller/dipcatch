<?php declare(strict_types=1);

namespace App\Billing\GooglePlay;

use App\Models\User;
use Illuminate\Support\Str;

/** What Google Play knows an account as: random, so a purchase finds its account without personal data. */
final class PlayAccountId
{
    /** Made once, and never changed: a purchase made with it must keep finding the account. */
    public static function for(User $user): string
    {
        if ($user->play_account_id !== null) {
            return $user->play_account_id;
        }

        // Two requests at once must end up with the same one.
        User::query()->whereKey($user->id)->whereNull('play_account_id')->update(['play_account_id' => (string) Str::uuid()]);

        return (string) $user->refresh()->play_account_id;
    }
}

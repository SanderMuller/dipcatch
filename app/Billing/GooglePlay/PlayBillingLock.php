<?php declare(strict_types=1);

namespace App\Billing\GooglePlay;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * One thing at a time for an account's Google Play billing. Two answers of
 * Google about one purchase can be stored in the wrong order, and two
 * purchases of one account must see each other.
 */
final class PlayBillingLock
{
    /** Longer than the calls to Google and Stripe take together. */
    private const int LOCK_SECONDS = 60;

    /** The app and Google's own notification report one purchase at the same moment. */
    private const int WAIT_SECONDS = 10;

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $work
     * @return TResult
     *
     * @throws LockTimeoutException
     */
    public static function hold(int $userId, Closure $work): mixed
    {
        $lock = Cache::lock("billing:play:{$userId}", self::LOCK_SECONDS);
        $lock->block(self::WAIT_SECONDS);

        try {
            return $work();
        } finally {
            $lock->release();
        }
    }
}

<?php declare(strict_types=1);

namespace App\Actions\Shops;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/**
 * How many reads one account may make per minute, across every path that
 * fetches one — adding a shop, creating a product, and asking for a recheck.
 *
 * One budget rather than one per tool: the shops do not care which tool
 * asked, and a caller that could spend the budget twice would be throttled
 * by the shops instead of by us.
 */
final readonly class ProbeBudget
{
    /**
     * Public so a caller-facing message can state the number.
     *
     * Matches `dipcatch.fetcher.rate_limit_per_minute`, the ceiling the
     * fetcher already holds each host to, so one account working through a
     * list of products is paced by the shops rather than by a tighter budget
     * stacked on top of them. It sat at twelve, which made this the binding
     * limit and left an agent triaging candidate shops instead of adding
     * them — and breadth is the whole point of adding a shop.
     *
     * A page fetch and a live API read spend from it. Confirming a draft
     * writes what the earlier probe already read, so a shop costs one read,
     * not two.
     */
    public const int PER_MINUTE = 30;

    /**
     * Take one page from this account's budget. Returns null when it was
     * given, or the seconds to wait when it was not.
     */
    public function spend(User $user): ?int
    {
        $key = self::key($user);

        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            return max(1, RateLimiter::availableIn($key));
        }

        RateLimiter::increment($key);

        return null;
    }

    private static function key(User $user): string
    {
        return "dipcatch:probe:user:{$user->id}";
    }
}

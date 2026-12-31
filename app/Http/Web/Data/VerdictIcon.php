<?php declare(strict_types=1);

namespace App\Http\Web\Data;

use App\Enums\PriceVerdict as Verdict;

/** A Heroicon, so the label is told apart from the other badges without reading it. */
enum VerdictIcon: string
{
    case ArrowTrendingDown = 'arrow-trending-down';
    case Equals = 'equals';
    case ArrowTrendingUp = 'arrow-trending-up';

    public static function of(Verdict $verdict): self
    {
        return match ($verdict) {
            Verdict::Good => self::ArrowTrendingDown,
            Verdict::Normal => self::Equals,
            Verdict::High => self::ArrowTrendingUp,
        };
    }
}

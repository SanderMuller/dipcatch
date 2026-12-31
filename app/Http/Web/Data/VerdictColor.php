<?php declare(strict_types=1);

namespace App\Http\Web\Data;

use App\Enums\PriceVerdict as Verdict;

/** The badge colour. */
enum VerdictColor: string
{
    case Green = 'green';
    case Zinc = 'zinc';
    case Amber = 'amber';

    public static function of(Verdict $verdict): self
    {
        return match ($verdict) {
            Verdict::Good => self::Green,
            Verdict::Normal => self::Zinc,
            Verdict::High => self::Amber,
        };
    }
}

<?php declare(strict_types=1);

namespace App\Http\Web\Data;

final readonly class PriceVerdict
{
    public function __construct(
        public string $label,
        public VerdictColor $color,
        public VerdictIcon $icon,
        public ?string $range,
        public bool $lowestIn90Days,
    ) {}
}

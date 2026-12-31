<?php declare(strict_types=1);

namespace App\Http\Web\Data;

final readonly class Freshness
{
    public function __construct(
        public FreshnessState $state,
        public string $text,
        public ?string $hint,
    ) {}
}

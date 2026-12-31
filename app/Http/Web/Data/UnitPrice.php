<?php declare(strict_types=1);

namespace App\Http\Web\Data;

final readonly class UnitPrice
{
    /**
     * @param  array{label: string, hint: string, test: string|null}|null  $badge
     */
    public function __construct(
        public UnitPriceKind $kind,
        public string $text,
        public ?array $badge,
    ) {}
}

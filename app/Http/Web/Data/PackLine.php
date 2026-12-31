<?php declare(strict_types=1);

namespace App\Http\Web\Data;

final readonly class PackLine
{
    public function __construct(
        public string $text,
        public bool $estimated,
        public ?string $aside,
        public ?string $bundle,
    ) {}
}

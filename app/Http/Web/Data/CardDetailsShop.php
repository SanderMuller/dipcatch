<?php declare(strict_types=1);

namespace App\Http\Web\Data;

final readonly class CardDetailsShop
{
    public function __construct(
        public string $host,
        public string $name,
        public string $favicon,
        public bool $isHeadline,
        public bool $isBestValue,
        public Stock $stock,
        public string $stockText,
        public ?string $readAgo,
        public bool $linkOnly,
        public ?string $unitPrice,
        public string $pack,
    ) {}
}

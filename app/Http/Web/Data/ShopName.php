<?php declare(strict_types=1);

namespace App\Http\Web\Data;

final readonly class ShopName
{
    public function __construct(
        public string $host,
        public string $name,
        public string $favicon,
    ) {}
}

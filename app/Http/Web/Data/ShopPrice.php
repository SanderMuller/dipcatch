<?php declare(strict_types=1);

namespace App\Http\Web\Data;

final readonly class ShopPrice
{
    public function __construct(
        public string $text,
        public ?string $regular,
    ) {}
}

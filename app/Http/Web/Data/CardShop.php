<?php declare(strict_types=1);

namespace App\Http\Web\Data;

final readonly class CardShop
{
    public function __construct(
        public ShopLink $shop,
        public bool $isBest,
        public ?string $deadline,
        public ?string $unitPrice,
        public ?ShopPrice $price,
    ) {}
}

<?php declare(strict_types=1);

namespace App\Http\Web\Data;

final readonly class ProductCard
{
    /**
     * @param  array{text: string, deal: string|null}|null  $lowest
     * @param  list<CardShop>  $shops
     * @param  array{shop: ShopLink, deal: ShopDeal|null, deadline: string|null}|null  $bestShop
     */
    public function __construct(
        public string $id,
        public string $title,
        public ?string $image,
        public bool $active,
        public bool $atTarget,
        public bool $onList,
        public ?string $category,
        public HeadlinePrice $price,
        public ?PriceVerdict $verdict,
        /** Under a pack price, what it comes to per kilo, litre or piece. */
        public ?string $unitLine,
        /** The pack behind a per-unit figure. */
        public ?PackLine $pack,
        public ?string $regularUnitPrice,
        public ?string $deal,
        public ?array $lowest,
        public array $shops,
        public int $moreShops,
        /** Where the card does not compare shops: the one behind its price. */
        public ?array $bestShop,
    ) {}
}

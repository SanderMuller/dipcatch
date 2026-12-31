<?php declare(strict_types=1);

namespace App\Http\Web\Data;

/**
 * The hover panel of one product card.
 */
final readonly class CardDetails
{
    /**
     * @param  array{percent: int, title: string, since: string, was: string|null, now: string|null, sentence: string|null}|null  $drop
     * @param  list<array{shop: string, text: string}>  $deals
     * @param  list<array{shop: string, text: string}>  $upcoming
     * @param  list<CardDetailsShop>  $shops
     */
    public function __construct(
        public string $title,
        public ?string $image,
        public string $headline,
        public ?array $drop,
        public array $deals,
        public array $upcoming,
        public array $shops,
    ) {}
}

<?php declare(strict_types=1);

namespace App\Http\Web\Data;

final readonly class ShopDeal
{
    /**
     * @param  array{terms: string|null, at: string, unitPrice: array{text: string, estimated: bool}|null, untilThen: string|null, period: string}|null  $upcoming
     * @param  array{terms: string, regular: string|null}|null  $bundle
     * @param  array{quote: string|null, deadline: string|null}|null  $source
     */
    public function __construct(
        public ?array $upcoming,
        public ?array $bundle,
        public ?string $deadline,
        public ?array $source,
        public ?string $check,
    ) {}
}

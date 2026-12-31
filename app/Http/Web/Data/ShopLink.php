<?php declare(strict_types=1);

namespace App\Http\Web\Data;

/**
 * A shop that links out to the page that sells the product.
 */
final readonly class ShopLink
{
    public function __construct(
        public string $host,
        public string $name,
        public string $favicon,
        public string $href,
        public string $rel,
    ) {}
}

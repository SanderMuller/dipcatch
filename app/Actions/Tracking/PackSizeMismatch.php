<?php declare(strict_types=1);

namespace App\Actions\Tracking;

use App\Support\PackSize;

/**
 * The page sells a different amount from the shops already on the product.
 */
final readonly class PackSizeMismatch
{
    public function __construct(
        public PackSize $page,
        public ?PackSize $product,
    ) {}
}

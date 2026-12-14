<?php declare(strict_types=1);

namespace App\Actions\Tracking;

use App\Models\Shop;
use RuntimeException;

/**
 * The page is already on this product.
 */
final class DuplicateShop extends RuntimeException
{
    public function __construct(public readonly ?Shop $existing = null)
    {
        parent::__construct('That shop is already tracked on this product.');
    }

    /**
     * True when the page is already kept as a link rather than read.
     */
    public function existingIsReference(): bool
    {
        return $this->existing?->isReference() === true;
    }
}

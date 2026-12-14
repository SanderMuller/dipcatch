<?php declare(strict_types=1);

namespace App\Actions\Tracking;

use App\Models\Product;

final readonly class MatchResult
{
    /**
     * @param  list<Product>  $products  Best first. For `Tracked`, every product the page is on.
     */
    public function __construct(
        public MatchKind $kind,
        public array $products = [],
    ) {}

    public static function none(): self
    {
        return new self(MatchKind::None);
    }
}

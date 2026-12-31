<?php declare(strict_types=1);

namespace App\Actions\Tracking;

use App\Actions\Shops\ProbeOutcome;
use App\PriceAdapters\VariantCandidate;

/**
 * What a page says, before the user agrees to add it to one product.
 *
 * `snapshot` and `draft` are null when the probe did not succeed; the
 * outcome then carries the reason. The notes are values, not text, so each
 * caller words them for its own reader.
 */
final readonly class ShopPreview
{
    /**
     * @param  array<string, mixed>|null  $snapshot
     * @param  list<VariantCandidate>  $otherVariants  Set only when the probe picked the variant itself.
     * @param  list<string>  $trackedElsewhere  Titles of this user's other products on this page and variant.
     */
    public function __construct(
        public ProbeOutcome $outcome,
        public ?array $snapshot = null,
        public ?string $draft = null,
        public ?string $variantKey = null,
        public bool $variantPicked = false,
        public array $otherVariants = [],
        public ?PackSizeMismatch $packSizeMismatch = null,
        public bool $doubtsSameProduct = false,
        public array $trackedElsewhere = [],
        /** The AI check's chance that the page sells this product; null when nothing was checked. */
        public ?float $sameProductChance = null,
    ) {}

    public function isSuccess(): bool
    {
        return $this->draft !== null;
    }
}

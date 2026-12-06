<?php declare(strict_types=1);

namespace App\Actions\Tracking;

use App\Actions\Shops\ProbeOutcome;

/**
 * What a page says, before the user agrees to track it as a new product.
 *
 * `snapshot` and `draft` are null when the probe did not succeed; the
 * outcome then carries the reason.
 */
final readonly class NewProductPreview
{
    /**
     * @param  array<string, mixed>|null  $snapshot
     * @param  list<string>  $alreadyTrackedAs  Titles of this user's products already on this page and variant.
     */
    public function __construct(
        public ProbeOutcome $outcome,
        public ?array $snapshot,
        public array $alreadyTrackedAs,
        public ?string $draft,
    ) {}

    public function isSuccess(): bool
    {
        return $this->draft !== null;
    }
}

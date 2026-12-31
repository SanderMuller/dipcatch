<?php declare(strict_types=1);

namespace App\Http\Web\Data;

/**
 * One alert behind the bell.
 */
final readonly class AlertItem
{
    public function __construct(
        public string $id,
        public bool $unread,
        public ?string $ago,
        public bool $hasProduct,
        public ?string $image,
        public string $title,
        public ?string $body,
        public ?string $url,
        public ?string $host,
        public ?string $price,
        public ?string $pack,
        public ?string $unitFigure,
        public bool $leadsWithUnit,
        public ?string $change,
        public ?string $target,
        public ?string $betterValue,
        public ?string $bundleLabel,
        /** Struck through beside a bundle's price. */
        public ?string $regularPrice,
        public ?string $alsoCheck,
    ) {}
}

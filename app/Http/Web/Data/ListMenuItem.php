<?php declare(strict_types=1);

namespace App\Http\Web\Data;

final readonly class ListMenuItem
{
    public function __construct(
        public string $id,
        public string $title,
        public ?string $image,
        public string $detail,
        public int $listedAt,
    ) {}
}

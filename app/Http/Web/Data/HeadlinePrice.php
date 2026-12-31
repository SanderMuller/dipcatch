<?php declare(strict_types=1);

namespace App\Http\Web\Data;

final readonly class HeadlinePrice
{
    /**
     * @param  array{text: string, struck: bool, title: string|null}|null  $was
     * @param  array{percent: int, measured: string}|null  $drop
     */
    public function __construct(
        public string $text,
        public bool $active,
        public ?array $was,
        public ?array $drop,
    ) {}
}

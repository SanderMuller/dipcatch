<?php declare(strict_types=1);

namespace App\Http\Web\Data;

final readonly class AiFeature
{
    /**
     * @param  list<string>  $does
     */
    public function __construct(
        public string $value,
        public string $label,
        public array $does,
    ) {}
}

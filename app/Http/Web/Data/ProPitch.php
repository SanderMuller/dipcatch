<?php declare(strict_types=1);

namespace App\Http\Web\Data;

final readonly class ProPitch
{
    public function __construct(
        public bool $canBuy,
        public bool $offersTrial,
        public string $buttonLabel,
    ) {}
}

<?php declare(strict_types=1);

namespace App\Http\Web\Data;

/**
 * The offer of an AI feature at one place.
 */
final readonly class AiPrompt
{
    public function __construct(
        public string $place,
        public string $feature,
        public string $heading,
        public string $text,
        public string $switchedOnText,
    ) {}
}

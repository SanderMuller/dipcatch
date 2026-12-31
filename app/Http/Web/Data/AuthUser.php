<?php declare(strict_types=1);

namespace App\Http\Web\Data;

final readonly class AuthUser
{
    public function __construct(
        public string $name,
        public string $email,
        public string $initials,
        public bool $isAdmin,
        public bool $isPro,
        public bool $canUpgrade,
        public bool $needsTimezone,
    ) {}
}

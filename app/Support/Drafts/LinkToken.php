<?php declare(strict_types=1);

namespace App\Support\Drafts;

use App\Enums\ProbeFailure;
use App\Models\Product;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use JsonException;

/**
 * A page that DipCatch tried and could not read, for the "Keep as a link"
 * that follows. Encrypted, so only a page that failed for a reason worth
 * keeping it for ({@see ProbeFailure::isWorthKeepingAsLink()}) becomes a
 * link, with the reason the weekly retry reads. Not single use: the product
 * takes each page once.
 */
final readonly class LinkToken
{
    private const int TTL_SECONDS = 3600;

    private function __construct(
        public string $url,
        public ProbeFailure $reason,
    ) {}

    public static function issue(User $owner, Product $product, string $url, ProbeFailure $reason): string
    {
        return Crypt::encryptString(json_encode([
            'kind' => 'link',
            'at' => CarbonImmutable::now()->getTimestamp(),
            'uid' => $owner->id,
            'pid' => $product->id,
            'url' => $url,
            'reason' => $reason->value,
        ], JSON_THROW_ON_ERROR));
    }

    /** Null for a token that is edited, too old, or issued to another account or for another product. */
    public static function open(User $owner, Product $product, string $token): ?self
    {
        try {
            $payload = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return null;
        }

        if (! is_array($payload) || ($payload['kind'] ?? null) !== 'link' || ($payload['uid'] ?? null) !== $owner->id || ($payload['pid'] ?? null) !== $product->id) {
            return null;
        }

        $issuedAt = $payload['at'] ?? null;
        $url = $payload['url'] ?? null;
        $reason = is_string($payload['reason'] ?? null) ? ProbeFailure::tryFrom($payload['reason']) : null;

        if (! is_int($issuedAt) || $issuedAt + self::TTL_SECONDS < CarbonImmutable::now()->getTimestamp() || ! is_string($url) || $reason === null) {
            return null;
        }

        return new self($url, $reason);
    }
}

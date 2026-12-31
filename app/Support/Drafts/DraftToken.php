<?php declare(strict_types=1);

namespace App\Support\Drafts;

use App\Actions\Shops\ShopDraft;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use JsonException;

/**
 * Carries a probed snapshot between the preview call and the confirm call.
 *
 * The alternative — re-probing on confirm — spends a second of the six
 * fetches a user gets per minute, and would store whatever the *second* fetch
 * returned rather than what the user was shown and agreed to.
 *
 * It carries the snapshot rather than a decomposed draft so the confirm path
 * rebuilds through `ShopDraft::fromSnapshot()`, the same reader the web uses.
 * The snapshot stays in the cache and the client gets a short id for it, so it
 * cannot read or edit a price. The whole encrypted snapshot used to be the
 * token: ChatGPT warned its users about it as "suspicious content: opaque or
 * disguised payload", and an assistant had to copy a thousand characters
 * without a mistake. Stamped, so a stale draft is refused instead of quietly
 * writing an old one; and bound to the account it was issued for, so it means
 * what it claims — that this user saw this and agreed to it. And spent on
 * first use, so a replayed confirm cannot write the same product twice.
 */
final readonly class DraftToken
{
    private const int TTL_SECONDS = 900;

    /** Longer than the draft is valid, so a late confirm hears that it expired and not that it is unreadable. */
    private const int KEPT_SECONDS = 86400;

    private const string PREFIX = 'draft-';

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array{price?: ?string, title?: ?string, image?: ?string}  $selectors  The person's own, for a page read with them.
     */
    public static function issue(User $owner, array $snapshot, string $url, string $adapterKey, ?string $variantKey, ?string $productId = null, ?string $titleOverride = null, array $selectors = []): string
    {
        // Not a secret on its own: `open()` also checks the account.
        $id = self::PREFIX . Str::lower(Str::random());

        Cache::put(self::cacheKey($id), Crypt::encryptString(json_encode([
            'at' => CarbonImmutable::now()->getTimestamp(),
            'uid' => self::ownerKey($owner),
            'pid' => $productId,
            'snapshot' => $snapshot,
            'url' => $url,
            'adapterKey' => $adapterKey,
            'variantKey' => $variantKey,
            // A title the caller gave on the first call. Without this it was
            // read, accepted and dropped: the parameter looked like it worked.
            'titleOverride' => $titleOverride,
            // Only what the price was read with: another reader needs none.
            'selectors' => $adapterKey === 'user-selector' ? $selectors : [],
        ], JSON_THROW_ON_ERROR)), self::KEPT_SECONDS);

        return $id;
    }

    private static function cacheKey(string $id): string
    {
        return 'mcp:draft:' . $id;
    }

    private static function ownerKey(User $owner): string
    {
        $key = $owner->getKey();

        return is_scalar($key) ? (string) $key : '';
    }

    /**
     * The draft, or the reason it was refused. Each reason has its own
     * recovery for an MCP client; the browser extension recovers from all
     * of them the same way, by reading the page again.
     */
    public static function open(User $owner, string $token, ?string $productId = null, bool $countsItems = false): ShopDraft|DraftFailure
    {
        $stored = preg_match('/^' . self::PREFIX . '[a-z0-9]{16}$/D', $token) === 1 ? Cache::get(self::cacheKey($token)) : null;

        if (! is_string($stored)) {
            return DraftFailure::Malformed;
        }

        try {
            $payload = json_decode(Crypt::decryptString($stored), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return DraftFailure::Malformed;
        }

        if (! is_array($payload)) {
            return DraftFailure::Malformed;
        }

        $issuedAt = $payload['at'] ?? null;

        if (! is_int($issuedAt)) {
            return DraftFailure::Malformed;
        }

        if ($issuedAt + self::TTL_SECONDS < CarbonImmutable::now()->getTimestamp()) {
            return DraftFailure::Expired;
        }

        // Bound to its issuer: a draft is a record that one account approved
        // what it was shown, so another account cannot spend it.
        if (($payload['uid'] ?? null) !== self::ownerKey($owner)) {
            return DraftFailure::WrongOwner;
        }

        // The probe checked this snapshot against one product's currency, so
        // confirming it onto a different product would write a shop that
        // product's own guard would have refused.
        if (($payload['pid'] ?? null) !== $productId) {
            return DraftFailure::WrongProduct;
        }

        $snapshot = $payload['snapshot'] ?? null;
        $url = $payload['url'] ?? null;
        $adapterKey = $payload['adapterKey'] ?? null;
        $variantKey = $payload['variantKey'] ?? null;
        $titleOverride = $payload['titleOverride'] ?? null;

        if (! is_array($snapshot) || ! is_string($url) || ! is_string($adapterKey)) {
            return DraftFailure::Malformed;
        }

        // Last, so a token refused for any other reason stays usable once
        // that is fixed. `add` is atomic: two confirms sent at once cannot
        // both pass.
        if (! Cache::add('mcp:draft-spent:' . $token, true, self::TTL_SECONDS)) {
            return DraftFailure::Spent;
        }

        $clean = [];

        foreach ($snapshot as $key => $value) {
            if (is_string($key)) {
                $clean[$key] = $value;
            }
        }

        $selectors = is_array($payload['selectors'] ?? null) ? $payload['selectors'] : [];

        return ShopDraft::fromSnapshot(
            snapshot: $clean,
            url: $url,
            adapterKey: $adapterKey,
            priceSelector: self::selector($selectors, 'price'),
            titleSelector: self::selector($selectors, 'title'),
            imageSelector: self::selector($selectors, 'image'),
            variantKey: is_string($variantKey) ? $variantKey : null,
            titleOverride: is_string($titleOverride) ? $titleOverride : null,
            countsItems: $countsItems,
        );
    }

    /**
     * @param  array<array-key, mixed>  $selectors
     */
    private static function selector(array $selectors, string $key): ?string
    {
        $value = $selectors[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}

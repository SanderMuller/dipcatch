<?php declare(strict_types=1);

namespace App\Actions\Tracking;

use App\Actions\Shops\AttachShop;
use App\Actions\Shops\KeepShopAsLink;
use App\Billing\PlanLimitReached;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Services\ShopFetcher\HostFetchMemory;
use App\Support\Drafts\DraftFailure;
use App\Support\Drafts\DraftToken;
use App\Support\UrlNormalizer;
use Illuminate\Database\UniqueConstraintViolationException;
use InvalidArgumentException;

/**
 * Attaches the shop a {@see PreviewShopForProduct} draft describes, or keeps
 * a page that cannot be read as a link.
 */
final readonly class ConfirmShop
{
    public function __construct(
        private AttachShop $attach,
        private KeepShopAsLink $keepAsLink,
        private HostFetchMemory $hostMemory,
    ) {}

    /**
     * @throws PlanLimitReached
     * @throws DuplicateShop
     */
    public function __invoke(User $user, Product $product, string $draftToken): Shop|DraftFailure
    {
        $draft = DraftToken::open($user, $draftToken, $product->id, countsItems: $product->category?->department()->countsItems() === true);

        if ($draft instanceof DraftFailure) {
            return $draft;
        }

        if ($product->shops()->where('url', $draft->url)->exists()) {
            throw new DuplicateShop();
        }

        try {
            return ($this->attach)($product, $draft);
        } catch (UniqueConstraintViolationException) {
            // Same page as a shop already on the product, written differently
            // (`www.`, a trailing slash): the url_hash unique index catches it.
            throw new DuplicateShop();
        }
    }

    /**
     * Keep the URL without reading it. No fetch, so it costs nothing from the
     * page budget, and the weekly retry promotes it if the page ever becomes
     * readable. `$reason` is why the page could not be read, for a caller that
     * tried it.
     *
     * @throws InvalidArgumentException when the URL cannot be parsed.
     * @throws PlanLimitReached
     * @throws DuplicateShop
     */
    public function keepAsLink(Product $product, string $url, ?string $reason = null): Shop
    {
        $normalized = UrlNormalizer::normalize($url);

        $existing = $product->shops()->where('url_hash', UrlNormalizer::hash($normalized))->first();

        if ($existing instanceof Shop) {
            throw new DuplicateShop($existing);
        }

        return ($this->keepAsLink)($product, $normalized, $reason ?? $this->unreadableReason($normalized));
    }

    /**
     * How this host refused DipCatch in the last day (blocked before silent), or null.
     *
     * Read from what the fetcher already remembers rather than by asking the
     * shop again — the caller is keeping this link precisely because asking
     * did not work.
     */
    private function unreadableReason(string $normalized): ?string
    {
        $host = UrlNormalizer::normalizeHost((string) parse_url($normalized, PHP_URL_HOST));

        if ($host === '') {
            return null;
        }

        return match (true) {
            $this->hostMemory->count($host, HostFetchMemory::KIND_BLOCKED) > 0 => HostFetchMemory::KIND_BLOCKED,
            $this->hostMemory->count($host, HostFetchMemory::KIND_SILENT) > 0 => HostFetchMemory::KIND_SILENT,
            default => null,
        };
    }
}

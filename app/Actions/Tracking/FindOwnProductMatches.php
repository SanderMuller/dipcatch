<?php declare(strict_types=1);

namespace App\Actions\Tracking;

use App\Actions\Shops\ShopDraft;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Support\UrlNormalizer;
use Illuminate\Database\Eloquent\Builder as EloquentQueryBuilder;
use InvalidArgumentException;

/**
 * Finds which of the user's own products a page belongs to, so the browser
 * extension can offer "add this shop to X" instead of a second product.
 *
 * Free evidence only: the page's address, its barcode and its title. Only
 * the user's own products are read.
 */
final readonly class FindOwnProductMatches
{
    /**
     * Below this a title is not offered at all.
     *
     * A title never makes a match strong on its own. Measured on 2026-12-02,
     * trigram similarity scored "Sony WH-1000XM5" against "WH-1000XM4" at
     * 0.87 and Ariel against Persil at 0.67, while true matches written by
     * two shops scored from 0.31 to 1.0. No threshold separates them, so a
     * title only ever proposes candidates for the user to pick from.
     */
    private const float CANDIDATE_SIMILARITY = 0.3;

    private const int MAX_CANDIDATES = 3;

    public function __invoke(User $user, ShopDraft $draft): MatchResult
    {
        $tracked = $this->trackedShops($user, $draft->url, $draft->variantKey);

        if ($tracked !== []) {
            return self::tracked($tracked);
        }

        $byGtin = $this->byGtin($user, $draft);

        if (count($byGtin) === 1) {
            return new MatchResult(MatchKind::Strong, $byGtin);
        }

        if (count($byGtin) > 1) {
            return new MatchResult(MatchKind::Choose, array_slice($byGtin, 0, self::MAX_CANDIDATES));
        }

        return $this->byTitle($user, $draft);
    }

    /**
     * The user's shops on this page, found by the dedupe key, before anything
     * is fetched.
     *
     * With `$anyVariant`, every variant counts: a page that serves several is
     * reported with all of them. Otherwise the variant must be the same, and
     * a null key matches only a null key.
     *
     * @return list<Shop>
     */
    public function trackedShops(User $user, string $url, ?string $variantKey = null, bool $anyVariant = false): array
    {
        try {
            $hash = UrlNormalizer::hash(UrlNormalizer::normalize($url));
        } catch (InvalidArgumentException) {
            return [];
        }

        $query = Shop::query()
            ->with('product')
            ->where('url_hash', $hash)
            ->whereHas('product', fn (EloquentQueryBuilder $products) => $products->where('user_id', $user->getKey()));

        if (! $anyVariant) {
            $variantKey === null
                ? $query->whereNull('variant_key')
                : $query->where('variant_key', $variantKey);
        }

        return array_values($query->get()->all());
    }

    /**
     * @param  list<Shop>  $shops
     */
    public static function tracked(array $shops): MatchResult
    {
        $products = [];

        foreach ($shops as $shop) {
            if ($shop->product instanceof Product) {
                $products[$shop->product->id] = $shop->product;
            }
        }

        return new MatchResult(MatchKind::Tracked, array_values($products));
    }

    /**
     * EAN-13 and GTIN-14 of one item differ only by leading zeros.
     */
    private static function canonicalGtin(?string $gtin): ?string
    {
        if ($gtin === null) {
            return null;
        }

        $digits = ltrim(trim($gtin), '0');

        return $digits === '' || ! ctype_digit($digits) ? null : $digits;
    }

    /**
     * @return list<Product>
     */
    private function byGtin(User $user, ShopDraft $draft): array
    {
        $gtin = self::canonicalGtin($draft->gtin);

        if ($gtin === null) {
            return [];
        }

        return array_values($this->ownProducts($user, $draft)
            ->whereHas('shops', fn (EloquentQueryBuilder $shops) => $shops->whereRaw("ltrim(trim(gtin), '0') = ?", [$gtin]))
            ->latest()
            ->get()
            ->all());
    }

    private function byTitle(User $user, ShopDraft $draft): MatchResult
    {
        $title = trim((string) ($draft->titleOverride ?? $draft->title));

        if ($title === '') {
            return MatchResult::none();
        }

        $ranked = $this->ownProducts($user, $draft)
            ->select('products.*')
            ->selectRaw('similarity(lower(title), lower(?)) as title_similarity', [$title])
            ->whereRaw('similarity(lower(title), lower(?)) >= ?', [$title, self::CANDIDATE_SIMILARITY])
            ->orderByDesc('title_similarity')
            ->limit(self::MAX_CANDIDATES)
            ->get();

        if ($ranked->isEmpty()) {
            return MatchResult::none();
        }

        return new MatchResult(MatchKind::Choose, array_values($ranked->all()));
    }

    /**
     * The user's products a shop in this currency could join. A product in
     * another currency would refuse the shop at the probe anyway.
     *
     * @return EloquentQueryBuilder<Product>
     */
    private function ownProducts(User $user, ShopDraft $draft): EloquentQueryBuilder
    {
        return Product::query()
            ->where('user_id', $user->getKey())
            ->where('currency', $draft->currency);
    }
}

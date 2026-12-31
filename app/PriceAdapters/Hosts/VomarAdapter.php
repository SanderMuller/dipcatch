<?php declare(strict_types=1);

namespace App\PriceAdapters\Hosts;

use App\PriceAdapters\AdapterContext;
use App\PriceAdapters\ExtractionResult;
use App\PriceAdapters\HostSpecificAdapter;
use App\PriceAdapters\OwnsHosts;
use App\PriceAdapters\PriceNormalizer;
use App\PriceAdapters\ShopAdapter;
use App\PriceAdapters\ShopSnapshot;
use App\Support\NuxtData;

/**
 * Host-specific adapter for vomar.nl. The page carries no JSON-LD and no
 * price meta tags: the product sits in the Nuxt `__NUXT_DATA__` payload, as
 * a record with `articleNumber`, `description`, `contents`, `unit`, `price`
 * and `images` (observed 2026-12-31; before that the site was a Nuxt 2 app
 * with the same fields in a script). The page no longer states an EAN, so a
 * stored one is left alone.
 */
final readonly class VomarAdapter implements HostSpecificAdapter, OwnsHosts, ShopAdapter
{
    private const string IMAGE_BASE = 'https://d3vricquk1sjgf.cloudfront.net/';

    public function key(): string
    {
        return 'vomar';
    }

    public function ownedHosts(): array
    {
        return ['vomar.nl'];
    }

    public function extract(string $url, string $html, ?AdapterContext $context = null): ExtractionResult
    {
        if (! HostUrl::matchesAny($url, $this->ownedHosts())) {
            return ExtractionResult::skip();
        }

        $data = NuxtData::decode($html);

        if ($data === null) {
            return ExtractionResult::failed('vomar_no_payload');
        }

        $productId = HostUrl::lastNumericSegment($url);

        if ($productId === null) {
            // A category or search URL names no article, so any product in
            // the payload would be a guess.
            return ExtractionResult::failed('vomar_no_product_id');
        }

        $record = NuxtData::recordsFor($data, ['articleNumber', 'price'], 'articleNumber', $productId)[0] ?? null;

        if ($record === null) {
            return ExtractionResult::failed('vomar_no_product');
        }

        $price = PriceNormalizer::fromMixed(NuxtData::value($data, $record, 'price'));

        if ($price === null) {
            return ExtractionResult::failed('vomar_no_price');
        }

        $title = NuxtData::value($data, $record, 'description');

        return ExtractionResult::success(new ShopSnapshot(
            title: is_string($title) && $title !== '' ? $title : 'Unknown',
            imageUrl: self::imageUrl($data, $record),
            price: $price,
            currency: 'EUR',
            // The payload carries no availability flag; the shop only serves
            // pages for products it lists, and a delisted id answers 404.
            inStock: true,
            raw: ['source' => 'vomar'],
            packSize: self::packSize($data, $record),
            packSizeAuthoritative: true,
        ));
    }

    /**
     * @param  list<mixed>  $data
     * @param  array<string, mixed>  $record
     */
    private static function packSize(array $data, array $record): ?string
    {
        $contents = NuxtData::value($data, $record, 'contents');
        $unit = NuxtData::value($data, $record, 'unit');

        return is_numeric($contents) && is_string($unit) && $unit !== '' ? $contents . ' ' . $unit : null;
    }

    /**
     * @param  list<mixed>  $data
     * @param  array<string, mixed>  $record
     */
    private static function imageUrl(array $data, array $record): ?string
    {
        $images = NuxtData::value($data, $record, 'images');
        $first = is_array($images) ? NuxtData::value($data, ['image' => $images[0] ?? null], 'image') : null;

        if (! is_array($first)) {
            return null;
        }

        /** @var array<string, mixed> $first */
        $path = NuxtData::value($data, $first, 'fileName');

        return is_string($path) && $path !== '' ? self::IMAGE_BASE . ltrim($path, '/') : null;
    }
}

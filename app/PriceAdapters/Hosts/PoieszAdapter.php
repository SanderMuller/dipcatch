<?php declare(strict_types=1);

namespace App\PriceAdapters\Hosts;

use App\PriceAdapters\AdapterContext;
use App\PriceAdapters\BundleOffer;
use App\PriceAdapters\ExtractionResult;
use App\PriceAdapters\HostSpecificAdapter;
use App\PriceAdapters\OwnsHosts;
use App\PriceAdapters\PriceNormalizer;
use App\PriceAdapters\PromotionWindow;
use App\PriceAdapters\ShopAdapter;
use App\PriceAdapters\ShopSnapshot;
use App\Services\Poiesz\PoieszOffers;
use App\Support\Gtin;
use App\Support\Numeric;
use App\Support\NuxtData;

/**
 * Host-specific adapter for the Poiesz webshop. The page carries no JSON-LD,
 * microdata or price meta tags — everything lives in the Nuxt
 * `__NUXT_DATA__` payload, a flat array where object values are indices into
 * that same array. The product record holds `name`, `imageUrl`, `packaging`,
 * `ean`, `promotionLabel` ("aanbieding", "1+1 GRATIS", null without an
 * offer) and `price`, a record of its own: `amount`, `regular` (the price an
 * offer replaces) and `perUnit`, the price per kilo or litre (observed
 * 2026-12-31). The page states no offer period; {@see PoieszOffers} reads it
 * from the offers feed.
 *
 * The payload also carries recommended products, so the record is matched on
 * the id in the URL.
 */
final readonly class PoieszAdapter implements HostSpecificAdapter, OwnsHosts, ShopAdapter
{
    public function __construct(private PoieszOffers $offers) {}

    public function key(): string
    {
        return 'poiesz';
    }

    public function ownedHosts(): array
    {
        return ['poiesz-supermarkten.nl'];
    }

    public function extract(string $url, string $html, ?AdapterContext $context = null): ExtractionResult
    {
        if (! HostUrl::matchesAny($url, $this->ownedHosts())) {
            return ExtractionResult::skip();
        }

        $data = NuxtData::decode($html);

        if ($data === null) {
            return ExtractionResult::failed('poiesz_no_payload');
        }

        $productId = HostUrl::lastNumericSegment($url);

        if ($productId === null) {
            // Without an id there is nothing to match on, and the payload
            // carries recommended products with the same shape — guessing
            // would price a different article.
            return ExtractionResult::failed('poiesz_no_product_id');
        }

        $record = NuxtData::recordsFor($data, ['price', 'name', 'id'], 'id', $productId)[0] ?? null;

        if ($record === null) {
            return ExtractionResult::failed('poiesz_no_product');
        }

        $priceRecord = self::child($data, $record, 'price');
        $price = PriceNormalizer::fromMixed(NuxtData::value($data, $priceRecord, 'amount'));

        if ($price === null) {
            return ExtractionResult::failed('poiesz_no_price');
        }

        // A payload without the offer fields says nothing about an offer, so
        // it must not clear a stored one.
        $statesOffer = array_key_exists('promotionLabel', $record);
        $label = NuxtData::value($data, $record, 'promotionLabel');
        $label = is_string($label) && $label !== '' ? $label : null;
        $window = $label === null ? null : $this->runningWindow($productId, $label);
        $bundle = $label === null ? null : BundleOffer::fromLabel($label, $price);

        $title = NuxtData::value($data, $record, 'name');
        $image = NuxtData::value($data, $record, 'imageUrl');
        $packaging = NuxtData::value($data, $record, 'packaging');

        $content = self::content($data, $priceRecord, $price);

        return ExtractionResult::success(new ShopSnapshot(
            title: is_string($title) && $title !== '' ? $title : 'Unknown',
            imageUrl: is_string($image) && $image !== '' ? $image : null,
            price: $price,
            currency: 'EUR',
            // The payload carries no availability flag; the webshop only
            // lists products it sells, so an extracted product is in stock.
            inStock: true,
            raw: ['source' => 'poiesz'],
            packSize: is_string($packaging) ? $packaging : null,
            packSizeAuthoritative: true,
            gtin: Gtin::normalize(NuxtData::value($data, $record, 'ean')),
            gtinAuthoritative: true,
            promotionWindow: $window,
            // An unknown period keeps the stored one, except under a bundle:
            // an ended period from an earlier offer would cancel the bundle
            // the page shows now.
            promotionWindowAuthoritative: $statesOffer && ($label === null || $window !== null || $bundle !== null),
            bundleOffer: $bundle,
            bundleOfferAuthoritative: $statesOffer,
            claimedRegularPrice: self::claimedRegularPrice($data, $priceRecord, $price),
            claimAuthoritative: array_key_exists('regular', $priceRecord),
            altPackSizes: $content,
            // A page without a usable price per kilo or litre says nothing,
            // and must not clear what an earlier read stored.
            altPackSizesAuthoritative: $content !== [],
        ));
    }

    /**
     * The pack's content, worked out from the price per kilo or litre: "2.00
     * Stuks" at 3.29 and 28.36 per kilo is 116 g. That price is rounded to
     * cents, so it fits a range of contents: the roundest whole number in it
     * is taken, and none when no whole number fits.
     *
     * @param  list<mixed>  $data
     * @param  array<string, mixed>  $priceRecord
     * @return list<string>
     */
    private static function content(array $data, array $priceRecord, string $price): array
    {
        $perUnit = self::child($data, $priceRecord, 'perUnit');
        $rate = NuxtData::value($data, $perUnit, 'amount');
        $unit = match (NuxtData::value($data, $perUnit, 'unit')) {
            'KG' => 'g',
            'LT' => 'ml',
            default => null,
        };

        if (! is_numeric($rate) || (float) $rate <= 0.005 || $unit === null) {
            return [];
        }

        $least = (float) $price * 1000 / ((float) $rate + 0.005);
        $most = (float) $price * 1000 / ((float) $rate - 0.005);

        foreach ([50, 10, 5, 1] as $step) {
            $content = (int) round((float) $price * 1000 / (float) $rate / $step) * $step;

            if ($content > 0 && $content >= $least && $content <= $most) {
                return ["{$content} {$unit}"];
            }
        }

        return [];
    }

    /**
     * A field that is a record itself, or an empty one when it is not.
     *
     * @param  list<mixed>  $data
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private static function child(array $data, array $record, string $key): array
    {
        $child = NuxtData::value($data, $record, $key);

        if (! is_array($child)) {
            return [];
        }

        /** @var array<string, mixed> $child */
        return $child;
    }

    private function runningWindow(string $productId, string $label): ?PromotionWindow
    {
        $window = $this->offers->windowFor($productId, $label);

        return $window?->isRunning() === true ? $window : null;
    }

    /**
     * @param  list<mixed>  $data
     * @param  array<string, mixed>  $priceRecord
     */
    private static function claimedRegularPrice(array $data, array $priceRecord, string $price): ?string
    {
        $regular = PriceNormalizer::fromMixed(NuxtData::value($data, $priceRecord, 'regular'));

        return $regular !== null && bccomp(Numeric::str($regular), Numeric::str($price), 2) > 0 ? $regular : null;
    }
}

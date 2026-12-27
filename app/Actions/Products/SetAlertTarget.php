<?php declare(strict_types=1);

namespace App\Actions\Products;

use App\Models\Product;
use App\Models\Shop;
use App\Support\Numeric;
use App\Support\UnitTargetConversion;
use App\Support\UnitTargetMath;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Sets the one price a product alerts at, from a price per unit, a percentage
 * under today's best, or the price of one shop's pack. Returns the product as
 * saved, with its shops loaded, or the reason nothing was stored.
 *
 * @phpstan-type Target array{target: string, unit: string, shop: ?string}
 */
final readonly class SetAlertTarget
{
    /**
     * @param  int|float|numeric-string  $value
     * @param  string|null  $shownUnit  The unit the person saw the price in; another one by now is refused.
     */
    public function perUnit(Product $product, int|float|string $value, ?string $shownUnit = null): Product|AlertTargetRefusal
    {
        return $this->store($product, static function (Product $locked) use ($value, $shownUnit): array|AlertTargetRefusal {
            $unit = $locked->comparablePacks()->unit();

            return match (true) {
                $shownUnit !== null && $shownUnit !== $unit => AlertTargetRefusal::UnitChanged,
                $unit === null => AlertTargetRefusal::NoUnit,
                default => ['target' => self::fourDecimalsDown($value), 'unit' => $unit, 'shop' => null],
            };
        });
    }

    /**
     * Under today's best per unit, off the winner's pack price; while nobody
     * wins, off the price of the given shop's pack.
     */
    public function percentUnderBest(Product $product, string $percent, ?string $shopId): Product|AlertTargetRefusal
    {
        return $this->store($product, static function (Product $locked) use ($percent, $shopId): array|AlertTargetRefusal {
            $shop = self::shop($locked, $shopId);

            if ($shop instanceof AlertTargetRefusal) {
                return $shop;
            }

            $packs = $locked->comparablePacks();
            $winner = $locked->bestValueShop();
            $winnerSize = $winner === null ? null : $packs->for($winner)?->size;
            $unit = $packs->unit();

            if ($winner?->current_price !== null && $winnerSize !== null && $unit !== null) {
                return self::target(UnitTargetMath::percentUnderPack((string) $winner->current_price, $percent, UnitTargetMath::perPack($winnerSize)), $unit, shopId: null, refusal: AlertTargetRefusal::PercentageTooHigh);
            }

            if ($shop?->current_price === null) {
                return AlertTargetRefusal::PercentageNeedsShop;
            }

            return self::target(UnitTargetMath::percentUnderPack((string) $shop->current_price, $percent, '1'), UnitTargetConversion::PACK, (string) $shop->id, AlertTargetRefusal::PercentageTooHigh);
        });
    }

    /**
     * A pack whose size the shop or the owner states sets a price per unit. A
     * size borrowed from the other shops can be another pack, so any other
     * pack is compared with its own shop's price only.
     */
    public function packPrice(Product $product, string $price, ?string $shopId): Product|AlertTargetRefusal
    {
        return $this->store($product, static function (Product $locked) use ($price, $shopId): array|AlertTargetRefusal {
            $shop = self::shop($locked, $shopId) ?? AlertTargetRefusal::PackPriceNeedsShop;

            if ($shop instanceof AlertTargetRefusal) {
                return $shop;
            }

            $packs = $locked->comparablePacks();
            $unit = $packs->unit();
            $pack = $packs->for($shop);

            if ($unit !== null && $pack?->size !== null && $pack->isOwnSize()) {
                return self::target(UnitTargetMath::fromPackPrice($price, UnitTargetMath::perPack($pack->size)), $unit, shopId: null, refusal: AlertTargetRefusal::PackPriceTooLow);
            }

            return self::target(UnitTargetMath::fromPackPrice($price, '1'), UnitTargetConversion::PACK, (string) $shop->id, AlertTargetRefusal::PackPriceTooLow);
        });
    }

    /**
     * Under the lock a price check takes: the unit a target is stored in is
     * read here, and a check moving the product to another unit in between
     * would store the number in a unit nobody chose.
     *
     * @param  Closure(Product): (Target|AlertTargetRefusal)  $resolve
     */
    private function store(Product $product, Closure $resolve): Product|AlertTargetRefusal
    {
        return DB::transaction(function () use ($product, $resolve): Product|AlertTargetRefusal {
            $locked = Product::query()->with('shops')->lockForUpdate()->findOrFail($product->id);
            $target = $resolve($locked);

            if ($target instanceof AlertTargetRefusal) {
                return $target;
            }

            $locked->forceFill([
                'unit_price_target' => $target['target'],
                'unit_price_target_unit' => $target['unit'],
                'unit_price_target_shop_id' => $target['shop'],
                'unit_price_target_effective' => UnitTargetConversion::effective($target['target'], $target['unit'], $locked->comparablePacks()),
            ])->save();

            return $locked;
        });
    }

    /**
     * The best value without an id. With one, only a shop a shopper can buy
     * from: a target pinned to any other would be paused the moment it is set.
     */
    private static function shop(Product $product, ?string $shopId): Shop|AlertTargetRefusal|null
    {
        if ($shopId === null) {
            return $product->bestValueShop();
        }

        return $product->eligibleShops()->first(fn (Shop $candidate): bool => $candidate->id === $shopId) ?? AlertTargetRefusal::ShopNotBuyable;
    }

    /**
     * @return Target|AlertTargetRefusal
     */
    private static function target(?string $target, string $unit, ?string $shopId, AlertTargetRefusal $refusal): array|AlertTargetRefusal
    {
        return $target === null ? $refusal : ['target' => $target, 'unit' => $unit, 'shop' => $shopId];
    }

    /**
     * Cut to four decimals, never rounded up, so a stored target is never
     * above the figure the caller asked for — the same as the web forms.
     *
     * @param  int|float|numeric-string  $value
     */
    private static function fourDecimalsDown(int|float|string $value): string
    {
        // A cast to string would round a float to 14 digits.
        $written = strtolower(trim(is_float($value) ? json_encode($value, JSON_THROW_ON_ERROR) : (string) $value));
        [$digits, $exponent] = [...explode('e', $written, 2), '0'];
        // Further than its own digits reach, the figure is no price any more.
        $reach = strlen($digits) + 12;
        $places = clamp((int) $exponent, -$reach, $reach);
        $factor = bcpow('10', (string) abs($places));

        return $places < 0 ? bcdiv(Numeric::str($digits), $factor, 4) : bcmul(Numeric::str($digits), $factor, 4);
    }
}

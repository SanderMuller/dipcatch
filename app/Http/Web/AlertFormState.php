<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Models\Product;
use App\Models\User;
use App\Support\Numeric;
use App\Support\SealedState;
use App\Support\UnitTargetConversion;
use Illuminate\Validation\ValidationException;

/**
 * The price alert as the form loaded it: the target, the unit the field is in
 * and the shop a `pack` target is pinned to. It comes back sealed with the
 * save, for two reasons. A field left alone must not write over a target that
 * changed meanwhile. And a changed target is stored in the unit the person
 * saw, also when a price check moved the product to another unit since.
 */
final readonly class AlertFormState
{
    private const string USE = 'alert-form';

    private const string SUGGESTION = 'alert-suggestion';

    private function __construct(
        public string $productId,
        /** The product's comparison unit, or `pack` while no shop can win per unit. */
        public ?string $unit,
        public ?string $target,
        public ?string $packShopId,
    ) {}

    /** A target that cannot be expressed in the form's unit loads empty; the page names it beside the field. */
    public static function of(Product $product): self
    {
        $unit = $product->bestValueShop() === null ? UnitTargetConversion::PACK : $product->comparablePacks()->unit();
        $isPack = $unit === UnitTargetConversion::PACK;
        $target = ($product->unit_price_target_unit === UnitTargetConversion::PACK) === $isPack ? $product->effectiveUnitPriceTarget() : null;

        return new self(
            productId: $product->id,
            unit: $unit,
            // The column keeps four decimals, which the form would show as 7.0000.
            target: $target === null ? null : Numeric::trimmed($target),
            packShopId: $isPack && $target !== null ? $product->unit_price_target_shop_id : null,
        );
    }

    /**
     * @throws ValidationException
     */
    public static function open(User $user, Product $product, string $sealed): self
    {
        $data = SealedState::open($user, self::USE, $sealed);

        if ($data === null || ($data['product'] ?? null) !== $product->id) {
            throw ValidationException::withMessages(['alert_state' => __('This form is out of date. Reload the page and try again.')]);
        }

        return new self($product->id, self::string($data, 'unit'), self::string($data, 'target'), self::string($data, 'shop'));
    }

    public function seal(User $user): string
    {
        return SealedState::seal($user, self::USE, [
            'product' => $this->productId,
            'unit' => $this->unit,
            'target' => $this->target,
            'shop' => $this->packShopId,
        ]);
    }

    public function isPack(): bool
    {
        return $this->unit === UnitTargetConversion::PACK;
    }

    /** The suggested target as the page showed it, so saving can tell it was kept. */
    public static function sealSuggestion(User $user, Product $product, string $target): string
    {
        return SealedState::seal($user, self::SUGGESTION, ['product' => $product->id, 'target' => $target]);
    }

    /** Null for anything but a suggestion this page showed for this product. */
    public static function openSuggestion(User $user, Product $product, ?string $sealed): ?string
    {
        $data = $sealed === null ? null : SealedState::open($user, self::SUGGESTION, $sealed);

        return $data === null || ($data['product'] ?? null) !== $product->id ? null : self::string($data, 'target');
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function string(array $data, string $key): ?string
    {
        return is_string($data[$key] ?? null) ? $data[$key] : null;
    }
}

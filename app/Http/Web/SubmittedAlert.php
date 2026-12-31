<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Models\Product;
use App\Models\User;
use App\Support\Numeric;
use App\Support\UnitTargetGuide;
use App\Support\UnitTargetMath;
use Illuminate\Validation\ValidationException;
use SanderMuller\FluentValidation\ValidatedInput;

/**
 * The price alert a form sent, as the columns to store. The browser works out
 * what a percentage or an amount comes to while someone types; the server
 * works it out again here, and that is what is saved.
 *
 * @phpstan-type PackChoice array{shopId: string, host: string, shop: string, pack: string, perPack: float, price: ?float, unitPrice: ?float, ownerSize: ?string, ownerAmount: ?string, ownerUnit: ?string, shopSays: ?string}
 * @phpstan-type AlertValues array{unit_price_target?: ?string, unit_price_target_unit?: ?string, unit_price_target_shop_id?: ?string}
 */
final readonly class SubmittedAlert
{
    private function __construct(
        private AlertFormState $state,
        private ?string $target,
        private ?string $packShopId,
        /** "Remove target" on a target the field cannot show. */
        private bool $removesTarget,
        /** `price`, `percent` or `amount`: how the price on the "My own price" row is set. */
        private string $helper,
        private ?string $helperValue,
        /** The suggested target, when the person used it. */
        public ?string $suggestedTarget,
    ) {}

    /**
     * @throws ValidationException
     */
    public static function from(ValidatedInput $input, User $user, Product $product): self
    {
        return new self(
            state: AlertFormState::open($user, $product, $input->nullableString('alert_state', '')),
            target: $input->nullableString('unit_price_target'),
            packShopId: $input->nullableString('pack_shop_id'),
            removesTarget: $input->boolean('remove_target'),
            helper: $input->nullableString('alert_helper', 'price'),
            helperValue: $input->nullableString('alert_helper_value'),
            suggestedTarget: AlertFormState::openSuggestion($user, $product, $input->nullableString('kept_suggestion')),
        );
    }

    /**
     * Empty when the target was left alone: its shop may have sold out since
     * the page loaded, and a title edit must still save.
     *
     * @return AlertValues
     *
     * @throws ValidationException when a `pack` target has no shop of this product to buy it at, or the percentage or amount cannot be used
     */
    public function valuesFor(Product $product): array
    {
        if ($this->helperValue === null && $this->values($this->target, $this->packShopId) === []) {
            return [];
        }

        [$chosen, $best] = $this->chosenPack($product);
        $shopId = $this->state->isPack() ? $chosen['shopId'] ?? null : $this->packShopId;

        if ($this->helper === 'price' || $this->helperValue === null || $chosen === null || $best === null) {
            return $this->values($this->target, $shopId);
        }

        return $this->values(Numeric::trimmed($this->helperTarget($chosen, $best, $this->helperValue)), $shopId);
    }

    /**
     * @return AlertValues
     */
    private function values(?string $target, ?string $shopId): array
    {
        $shopChanged = $this->state->isPack() && $target !== null && $shopId !== $this->state->packShopId;

        if (! $this->removesTarget && ! $shopChanged && self::sameTarget($target, $this->state->target)) {
            return [];
        }

        return [
            'unit_price_target' => $target,
            'unit_price_target_unit' => $target === null ? null : $this->state->unit,
            'unit_price_target_shop_id' => $target !== null && $this->state->isPack() ? $shopId : null,
        ];
    }

    /**
     * The chosen pack and today's best one, as the form shows them. No pick
     * is the first pack. A pick that is not one of the packs is refused where
     * it counts: for a `pack` target, and for a helper worked out on it.
     *
     * @return array{0: PackChoice|null, 1: PackChoice|null}
     *
     * @throws ValidationException
     */
    private function chosenPack(Product $product): array
    {
        $guide = new UnitTargetGuide($product);
        $isPack = $this->state->isPack();
        $choices = $isPack ? $guide->pinnablePacks() : $guide->packs();
        $chosen = array_find($choices, fn (array $choice): bool => $choice['shopId'] === $this->packShopId);
        $isRefused = $this->packShopId !== null && $chosen === null && ($isPack || $this->helperValue !== null);
        $chosen ??= $choices[0] ?? null;

        if ($isRefused || ($isPack && $chosen === null && $this->target !== null)) {
            throw ValidationException::withMessages(['pack_shop_id' => __('Pick the pack you buy.')]);
        }

        // Today's best: the first pack per unit, or the chosen pack while no
        // shop can be compared per unit.
        return [$chosen, $isPack ? $chosen : ($choices[0] ?? null)];
    }

    /**
     * @param  PackChoice  $chosen
     * @param  PackChoice  $best
     *
     * @throws ValidationException
     */
    private function helperTarget(array $chosen, array $best, string $value): string
    {
        if ($this->helper === 'percent') {
            $target = $best['price'] === null ? null : UnitTargetMath::percentUnderPack(UnitTargetMath::decimal($best['price']), $value, UnitTargetMath::decimal($best['perPack']));

            return $target ?? throw ValidationException::withMessages(['alert_helper_value' => __('Enter a percentage between 0 and 100.')]);
        }

        $target = $chosen['price'] === null ? null : UnitTargetMath::amountUnder(UnitTargetMath::decimal($chosen['price']), $value, UnitTargetMath::decimal($chosen['perPack']));

        return $target ?? throw ValidationException::withMessages(['alert_helper_value' => __('Enter less than today’s price for your :pack.', ['pack' => $chosen['pack']])]);
    }

    private static function sameTarget(?string $a, ?string $b): bool
    {
        if ($a === null || $b === null) {
            return $a === $b;
        }

        return is_numeric($a) && is_numeric($b) && bccomp($a, $b, 4) === 0;
    }
}

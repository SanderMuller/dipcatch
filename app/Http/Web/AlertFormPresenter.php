<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Enums\AiPromptPlace;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Support\ComparablePacks;
use App\Support\ItemPricing;
use App\Support\MoneyFormatter;
use App\Support\OwnerPackSizeField;
use App\Support\ShopNames;
use App\Support\UnitTargetConversion;
use App\Support\UnitTargetGuide;
use App\Support\UnitWord;

/**
 * The price alert of the edit page and of the wizard's last step: one target,
 * per kilo, litre or piece while a shop can win per unit, or the price of one
 * shop's pack while none can. `resources/js/types/alert.ts` has the shapes.
 *
 * @phpstan-import-type SuggestionProps from AlertSuggestionPresenter
 */
final readonly class AlertFormPresenter
{
    public function __construct(private AlertSuggestionPresenter $suggestions) {}

    /**
     * @return array<string, mixed>
     */
    public function forWizard(Product $product, User $user): array
    {
        $guide = new UnitTargetGuide($product);
        $packs = $guide->packs();

        return [
            ...$this->base($product, $user, $guide, $packs),
            'unitWord' => UnitWord::noun($product->comparablePacks()->unit()) ?? __('unit'),
            'itemSize' => null,
            'history' => null,
            'today' => null,
            'suspended' => null,
            'suggestion' => [
                ...$this->suggestions->of($product, $user),
                // Without packs to choose between there is nothing to ask the AI.
                ...($packs === [] ? ['checking' => false] : []),
            ],
            ...$this->aiHelp($user),
        ];
    }

    /**
     * The suggestion is for a product without a target of its own, and needs
     * the packs it is a choice between.
     *
     * @return array<string, mixed>
     */
    public function forEdit(Product $product, User $user): array
    {
        $guide = new UnitTargetGuide($product);
        $packs = $guide->packs();
        $suggestion = $product->unit_price_target === null && $packs !== [] ? $this->suggestions->of($product, $user) : null;
        $showsSuggestion = $suggestion !== null && ($suggestion['checking'] || $suggestion['unitTarget'] !== null);

        return [
            ...$this->base($product, $user, $guide, $packs),
            ...self::anchors($product, hasPacks: $packs !== []),
            'history' => $guide->history(),
            'suspended' => self::suspended($product, $packs !== []),
            'suggestion' => $showsSuggestion ? $suggestion : null,
            ...($showsSuggestion ? $this->aiHelp($user) : ['aiPrompt' => null, 'proTeaser' => false]),
        ];
    }

    /**
     * @param  list<array{shopId: string, host: string, shop: string, pack: string, perPack: float, price: ?float, unitPrice: ?float, ownerSize: ?string, ownerAmount: ?string, ownerUnit: ?string, shopSays: ?string}>  $packs
     * @return array<string, mixed>
     */
    private function base(Product $product, User $user, UnitTargetGuide $guide, array $packs): array
    {
        $state = AlertFormState::of($product);

        return [
            'productId' => $product->id,
            'state' => $state->seal($user),
            'unit' => $state->unit,
            'comparesIn' => UnitWord::forCode($state->unit) ?? __('per pack'),
            'target' => $state->target,
            'packShopId' => $state->packShopId,
            'currency' => $product->currency,
            'packs' => $packs,
            'pinnablePacks' => $packs === [] ? $guide->pinnablePacks() : [],
            'strandedSizes' => $packs === [] ? [] : $guide->strandedOwnerSizes(),
            'sizeUnit' => OwnerPackSizeField::defaultUnit($product->comparablePacks()->unit()),
        ];
    }

    /**
     * What the AI shop check would add to the suggestion: the switch for a
     * plan that has it, the plans for one that has not.
     *
     * @return array{aiPrompt: array<string, string>|null, proTeaser: bool}
     */
    private function aiHelp(User $user): array
    {
        $canSwitchOn = ! $user->wantsShopChecks() && $user->entitlements()->allowsShopChecks();

        return [
            'aiPrompt' => $canSwitchOn ? AiPromptPresenter::at(AiPromptPlace::Alert, $user) : null,
            'proTeaser' => ! $user->wantsShopChecks() && ! $canSwitchOn,
        ];
    }

    /**
     * The unit the form speaks in, and today's best price per unit, which a
     * person sets an alert against. Both from one read of the comparison and
     * the shops the ranking uses, so the form names the best value every other
     * page names.
     *
     * @return array{unitWord: string, itemSize: ?float, today: ?string}
     */
    private static function anchors(Product $product, bool $hasPacks): array
    {
        $packs = $product->comparablePacks();
        // Where the product page leads with the price per item, so does the
        // form. The target is still stored per litre or kilo, so only with the
        // packs that convert what is typed.
        $items = $hasPacks ? $packs->leadingItems() : null;
        $best = $product->bestValueShop();
        $amount = $best === null ? null : self::unitPriceOf($best, $packs, $items);

        return [
            'unitWord' => UnitWord::noun($items === null ? $packs->unit() : ItemPricing::UNIT) ?? __('unit'),
            'itemSize' => $items?->itemSize,
            'today' => $best === null ? null : self::today($best, $amount),
        ];
    }

    private static function today(Shop $shop, ?string $amount): ?string
    {
        if ($amount === null) {
            return null;
        }

        return __('Now :amount at :host.', ['amount' => $amount, 'host' => ShopNames::label($shop->host)]);
    }

    /** At the precision the field beside it accepts. */
    private static function unitPriceOf(Shop $shop, ComparablePacks $packs, ?ItemPricing $items): ?string
    {
        $itemPrice = $items?->priceFor($shop);

        if ($itemPrice !== null) {
            return MoneyFormatter::each($itemPrice, $shop->currency);
        }

        $unitPrice = $packs->unitPriceOf($shop);

        return $unitPrice === null ? null : MoneyFormatter::unitPrice($unitPrice, $shop->currency) . ' ' . UnitWord::labelFor($packs->unit());
    }

    /**
     * A target the form cannot show in the unit it works in, "€0.25 per piece"
     * or "€22.80 for the pack at AH", with why. Null when the field shows it.
     *
     * @return array{notice: string, removal: string}|null
     */
    private static function suspended(Product $product, bool $hasPacks): ?array
    {
        if ($product->unit_price_target === null || AlertFormState::of($product)->target !== null) {
            return null;
        }

        $isPack = $product->unit_price_target_unit === UnitTargetConversion::PACK;
        $target = $isPack ? self::packTarget($product) : MoneyFormatter::unitPrice((string) $product->unit_price_target, $product->currency) . ' ' . UnitWord::forCode($product->unit_price_target_unit);
        $packs = $product->comparablePacks();

        return [
            'notice' => match (true) {
                // Still working: a pack target on a product that compares per
                // unit, waiting for its own shop to say how much is in the pack.
                $isPack && ! $product->isUnitTargetSuspended() => __('Your target of :target stays until that shop says how much is in its pack. Then it becomes a price per :unit. Set a price below to replace it, or remove it.', [
                    'target' => $target,
                    'unit' => UnitWord::noun($hasPacks && $packs->leadsWithItems() ? ItemPricing::UNIT : $packs->unit()) ?? __('unit'),
                ]),
                $isPack => __('Your target of :target is paused: that shop is sold out or no longer tracked. Pick the pack you buy below, or remove it.', ['target' => $target]),
                ! $hasPacks => __('Your target of :target is paused: no shop can be compared per unit right now. Set a price for the pack you buy below, or remove it.', ['target' => $target]),
                default => __('Your target of :target is paused: this product now compares :unit. Set a new target below, or remove it.', [
                    'target' => $target,
                    'unit' => (string) UnitWord::forCode($packs->unit()),
                ]),
            },
            'removal' => __('Your target of :target will be removed when you save.', ['target' => $target]),
        ];
    }

    private static function packTarget(Product $product): string
    {
        $shop = $product->shops->first(static fn (Shop $shop): bool => $shop->id === $product->unit_price_target_shop_id);

        return __(':price for the pack at :shop', [
            'price' => MoneyFormatter::format((string) $product->unit_price_target, $product->currency),
            'shop' => $shop === null ? __('a removed shop') : ShopNames::label($shop->host),
        ]);
    }
}

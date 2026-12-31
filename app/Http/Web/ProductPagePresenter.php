<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Actions\Products\CategoriseProduct;
use App\Billing\Entitlements;
use App\Billing\Plan;
use App\Billing\ProPitch;
use App\Http\Web\Data\ShopPrice;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Services\Drops\LargeDropConfirmation;
use App\Support\AlertRules;
use App\Support\HeadlinePrice;
use App\Support\PriceBeforeDiscount;
use Illuminate\Support\Collection;

/**
 * The top of the product page, its public link and its alert rules.
 * `resources/js/types/product-page.ts` has the shapes.
 */
final class ProductPagePresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function product(Product $product, HeadlinePrice $headline): array
    {
        $category = $product->category;
        $categorising = CategoriseProduct::isPending($product);

        return [
            'id' => $product->id,
            'title' => $product->title,
            'image' => $product->safeImageUrl(),
            'currency' => $product->currency,
            'active' => $product->active,
            'onList' => $product->isOnShoppingList(),
            'shopCount' => $product->shops->count(),
            'category' => $category === null ? null : ['value' => $category->value, 'label' => $category->label()],
            'categorising' => $categorising,
            'suggestedCategory' => $category === null && ! $categorising ? $product->suggested_category?->label() : null,
            'headline' => self::headline($product, $headline),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function headline(Product $product, HeadlinePrice $headline): array
    {
        $shop = $headline->shop;
        $perUnit = $headline->isPerUnit();

        return [
            'perUnit' => $perUnit,
            'price' => $perUnit
                ? new ShopPrice(text: $headline->text(), regular: ProductPresenter::regularUnitPrice($headline))
                : ShopPresenter::price($shop, $product->cheapest_price === null ? null : (string) $product->cheapest_price, $product->currency),
            'pack' => $perUnit ? ShopPresenter::packLine($headline->packLine()) : null,
            'unitLine' => $headline->unitLine(),
            'shop' => $shop instanceof Shop ? ShopPresenter::link($shop) : null,
            'deal' => $shop instanceof Shop ? DealPresenter::of(
                $shop,
                showSource: false,
                beforeDiscount: PriceBeforeDiscount::forShops($product, new Collection([$shop]))[$shop->id] ?? null,
                packs: $headline->packs,
            ) : null,
            'lowest' => self::lowest($headline),
            'change' => self::change($product, $headline),
        ];
    }

    /**
     * The lowest pack price, when another shop than the best value has it.
     *
     * @return array<string, mixed>|null
     */
    private static function lowest(HeadlinePrice $headline): ?array
    {
        $shop = $headline->lowestShop;

        if (! $shop instanceof Shop) {
            return null;
        }

        $percent = $headline->lowestCostsMorePercent();

        return [
            'line' => (string) $headline->packLine($shop)?->text(),
            'shop' => ShopPresenter::link($shop),
            'costsMore' => $percent === null ? null : __('That is :percent% more :unit than the best value.', [
                'percent' => $percent,
                'unit' => $headline->comparisonWord(),
            ]),
        ];
    }

    /**
     * The drop an alert fired on first, as the product cards show it; failing
     * that, what a running bundle saves on the single price. A drop the price
     * has climbed back out of reads as −0%: shown as none.
     *
     * @return array{kind: 'drop'|'below-regular', label: ?string, percent: int}|null
     */
    private static function change(Product $product, HeadlinePrice $headline): ?array
    {
        $percent = $product->activeDropPercent();
        $drop = $percent > 0 ? $product->activeDrop() : null;

        if ($drop !== null) {
            return ['kind' => 'drop', 'label' => $drop->wasLabel(), 'percent' => $percent];
        }

        $belowRegular = $headline->belowRegularPercent();

        return $belowRegular === null ? null : ['kind' => 'below-regular', 'label' => __('below the regular price'), 'percent' => $belowRegular];
    }

    /**
     * @return array{url: ?string, canShare: bool}
     */
    public static function sharing(Product $product, User $user): array
    {
        return ['url' => $product->publicShareUrl(), 'canShare' => $user->entitlements()->allowsSharing()];
    }

    /**
     * Every alert rule in words, the first one as the card's figure.
     *
     * @return array<string, mixed>
     */
    public static function alerts(Product $product, User $user): array
    {
        $rules = AlertRules::of($product);
        $first = array_shift($rules);
        $pack = $first['pack'] ?? null;

        return [
            'rule' => $first['value'] ?? __('Any drop'),
            'note' => match (true) {
                ($first['below'] ?? false) === false => null,
                $pack === null => __('when a price reaches it'),
                default => __('when a price reaches it (:pack)', ['pack' => $pack]),
            },
            'others' => array_map(static fn (array $rule): array => [
                'text' => $rule['below'] ? __('or :value or less', ['value' => $rule['value']]) : __('or :value', ['value' => $rule['value']]),
                'pack' => $rule['pack'] ?? null,
            ], $rules),
            // The chart shows a large drop the moment it is read; the alert
            // waits for a second reading. Say so, or the silence reads as a bug.
            'confirmingDrop' => app(LargeDropConfirmation::class)->isAwaited($product),
            'recheckHint' => ProPitch::for($user)?->canBuy === true ? __('Your plan checks each shop every :free hours. Pro checks every :pro hours, so a short deal reaches you sooner.', [
                'free' => Entitlements::of(Plan::Free)->recheckIntervalHours(),
                'pro' => Entitlements::of(Plan::Pro)->recheckIntervalHours(),
            ]) : null,
        ];
    }
}

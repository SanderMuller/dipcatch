<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Actions\Products\CategoriseProduct;
use App\Models\Product;
use App\Models\User;
use App\Services\TypeSafe\TypeSafeClient;

/**
 * A few products without a category on the dashboard, to file in one click.
 * Products with an AI suggestion come first. A product the person left
 * without a category on purpose (`category_set_by` user) is not asked about.
 */
final class UncategorisedProductsPresenter
{
    private const int SHOWN = 3;

    /**
     * Null when every product has a category, so the page does not carry the
     * list of categories for nothing.
     *
     * @return array{products: list<array<string, mixed>>, hasMore: bool, canSuggest: bool, categoryGroups: list<array{label: string, options: list<array{value: string, label: string}>}>}|null
     */
    public static function of(User $user): ?array
    {
        $ready = $user->products()
            ->whereNull('category')
            ->whereNull('category_set_by')
            ->orderByRaw('suggested_category IS NULL')
            ->latest()
            // One more than are shown, and a few spare for the ones still being
            // categorised, so the list still fills and can tell there are more.
            ->limit(self::SHOWN + 3)
            ->get()
            ->reject(CategoriseProduct::isPending(...));

        return $ready->isEmpty() ? null : [
            'products' => array_values($ready->take(self::SHOWN)->map(static fn (Product $product): array => [
                ...DashboardPresenter::tile($product),
                'suggested' => $product->suggested_category?->label(),
            ])->all()),
            'hasMore' => $ready->count() > self::SHOWN,
            'canSuggest' => self::canSuggest($user),
            'categoryGroups' => ProductFormPresenter::categoryGroups(),
        ];
    }

    /** Pro asks for a suggestion on the spot, as the edit form's button does. */
    public static function canSuggest(User $user): bool
    {
        return TypeSafeClient::configured() && $user->entitlements()->allowsAutoCategories();
    }
}

<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Actions\Products\UpdateProductDetails;
use App\Enums\AiPromptPlace;
use App\Enums\ProductCategory;
use App\Enums\ProductDepartment;
use App\Models\Product;
use App\Models\User;
use App\Services\TypeSafe\TypeSafeClient;
use App\Support\Iso4217;
use App\Support\UnitWord;
use Illuminate\Support\Str;

/** The fields of a product, for the edit page and the wizard's first step. */
final class ProductFormPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function forEdit(Product $product, User $user): array
    {
        return [
            'product' => [
                'id' => $product->id,
                'title' => $product->title,
                'shortTitle' => Str::limit($product->title, 40),
                'image' => ProductPresenter::thumbnail($product),
                'imageUrl' => $product->image_url,
                'currency' => $product->currency,
                'active' => $product->active,
                'priceDisplay' => $product->price_display->value ?? '',
                'category' => $product->category->value ?? '',
            ],
            'categoryGroups' => self::categoryGroups(),
            'categoryHelp' => self::categoryHelp($product, $user),
            'currencies' => array_keys(Iso4217::options()),
            // Null without a pack size on any shop: then there is no price per
            // unit to choose.
            'pricePer' => UnitWord::forCode($product->comparablePacks()->unit()),
            'shopImages' => self::shopImages($product),
        ];
    }

    /**
     * The photos the shops reported, to pick from instead of pasting an address.
     *
     * @return list<array{url: string, shop: array{host: string, name: string, favicon: string}}>
     */
    public static function shopImages(Product $product): array
    {
        $images = [];

        foreach (UpdateProductDetails::shopImages($product) as $url => $host) {
            $images[] = ['url' => $url, 'shop' => ShopPresenter::name($host)];
        }

        return $images;
    }

    /**
     * Every category, by department.
     *
     * @return list<array{label: string, options: list<array{value: string, label: string}>}>
     */
    public static function categoryGroups(): array
    {
        $groups = [];

        foreach (ProductCategory::grouped() as $department => $categories) {
            $groups[] = [
                'label' => ProductDepartment::from($department)->label(),
                'options' => array_map(static fn (ProductCategory $category): array => ['value' => $category->value, 'label' => $category->label()], $categories),
            ];
        }

        return $groups;
    }

    /**
     * What helps a product without a category: a suggestion that waits for an
     * answer, or a button to ask for one. Null while the AI has no key.
     *
     * @return array{canAsk: bool, suggestion: array{value: string, label: string}|null, aiPrompt: array<string, string>|null}|null
     */
    private static function categoryHelp(Product $product, User $user): ?array
    {
        if (! TypeSafeClient::configured()) {
            return null;
        }

        $suggested = $product->category === null ? $product->suggested_category : null;

        return [
            'canAsk' => $user->entitlements()->allowsAutoCategories(),
            'suggestion' => $suggested === null ? null : ['value' => $suggested->value, 'label' => $suggested->label()],
            'aiPrompt' => $product->category === null ? AiPromptPresenter::at(AiPromptPlace::ProductCategory, $user) : null,
        ];
    }
}

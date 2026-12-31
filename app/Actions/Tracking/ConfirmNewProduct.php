<?php declare(strict_types=1);

namespace App\Actions\Tracking;

use App\Actions\Products\CreateProductWithShop;
use App\Actions\Products\ProductDraft;
use App\Billing\PlanLimitReached;
use App\Enums\ProductCategory;
use App\Models\Product;
use App\Models\User;
use App\Support\Drafts\DraftFailure;
use App\Support\Drafts\DraftToken;

/**
 * Creates the product a {@see PreviewNewProduct} draft describes.
 */
final readonly class ConfirmNewProduct
{
    public function __construct(private CreateProductWithShop $create) {}

    /**
     * @throws PlanLimitReached
     */
    public function __invoke(User $user, string $draftToken, ?string $title = null, ?ProductCategory $category = null, ?string $imageUrl = null): Product|DraftFailure
    {
        $draft = DraftToken::open($user, $draftToken);

        if ($draft instanceof DraftFailure) {
            return $draft;
        }

        $product = ($this->create)(
            $user,
            new ProductDraft(
                title: $title ?? $draft->titleOverride ?? $draft->title ?? 'Untitled product',
                imageUrl: $imageUrl,
                category: $category,
            ),
            $draft,
        );

        return $product->load('shops');
    }
}

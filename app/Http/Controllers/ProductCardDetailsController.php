<?php declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Web\CardDetailsPresenter;
use App\Models\Product;
use App\Support\HeadlinePrice;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * The hover panel of one product card. The card fetches it when its panel
 * opens, so the product list and the dashboard do not carry a panel for every
 * card.
 */
final class ProductCardDetailsController extends Controller
{
    public function __invoke(Product $product): JsonResponse
    {
        Gate::authorize('view', $product);

        $product->load(['cheapestShop', 'shops', 'latestPriceDropEvent']);

        return response()->json(CardDetailsPresenter::of($product, HeadlinePrice::of($product)));
    }
}

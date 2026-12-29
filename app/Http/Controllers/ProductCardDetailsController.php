<?php declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\HeadlinePrice;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * The hover panel of one product card, as an HTML fragment.
 * `resources/js/card-details.js` fetches it when a card's panel opens, so the
 * product list and the dashboard do not carry a panel for every card.
 */
final class ProductCardDetailsController extends Controller
{
    public function __invoke(Product $product): View
    {
        Gate::authorize('view', $product);

        $product->load(['cheapestShop', 'shops', 'latestPriceDropEvent']);

        return view('components.product-card.details', [
            'product' => $product,
            'headline' => HeadlinePrice::of($product),
        ]);
    }
}

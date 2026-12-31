<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Services\ShopDiscovery\WebShopDiscovery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Stops following a product at one shop. */
final class ProductShopController extends Controller
{
    use ReadsOwnAccount;

    public function destroy(Request $request, string $product, string $shop, WebShopDiscovery $discovery): RedirectResponse
    {
        $product = $this->ownProduct($request, $product);
        $this->ownShop($product, $shop)->delete();

        // The cheapest offer is a derived column; removing a shop can change it.
        $product->refresh()->recomputeCheapestShop();
        $discovery->requeueIfStale($product->refresh());

        return back();
    }
}

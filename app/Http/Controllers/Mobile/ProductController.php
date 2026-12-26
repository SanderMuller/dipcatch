<?php declare(strict_types=1);

namespace App\Http\Controllers\Mobile;

use App\Actions\Products\UpdateProductDetails;
use App\Actions\Shops\RemoveTrackedShop;
use App\Billing\HistoryWindow;
use App\Charts\PriceHistorySeries;
use App\Enums\ExtensionErrorCode;
use App\Http\Controllers\Concerns\FindsOwnProduct;
use App\Http\Controllers\Controller;
use App\Http\Extension\ExtensionError;
use App\Http\Mobile\MobilePresenter;
use App\Http\Requests\Mobile\UpdateProductRequest;
use App\Models\Shop;
use App\Models\User;
use App\Services\ShopDiscovery\WebShopDiscovery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use SanderMuller\FluentValidation\FluentRule;

final class ProductController extends Controller
{
    use FindsOwnProduct;

    /** Every product at once: the app searches and sorts them itself, also without a connection. */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $products = $user->products()
            ->with(['cheapestShop', 'shops', 'latestPriceDropEvent'])
            ->orderBy('title')
            ->get();

        return response()->json(['products' => $products->map(MobilePresenter::product(...))]);
    }

    public function show(Request $request, string $product): JsonResponse
    {
        return response()->json(['product' => MobilePresenter::productDetail($this->ownedProduct($request, $product))]);
    }

    public function history(Request $request, string $product): JsonResponse
    {
        /** @var array{range?: ?string} $data */
        $data = $request->validate([
            'range' => FluentRule::string()->nullable()->in(array_map(strval(...), array_keys(HistoryWindow::filters(maxDays: null)))),
        ]);
        $range = $data['range'] ?? '90';

        // The plan's limit is applied by the series, whatever range is asked for.
        $chart = new PriceHistorySeries($this->ownedProduct($request, $product), $range)->fluxChart();

        return response()->json(['history' => MobilePresenter::history($chart, $range)]);
    }

    public function update(UpdateProductRequest $request, string $product, UpdateProductDetails $updateDetails): JsonResponse
    {
        $owned = $this->ownedProduct($request, $product);
        $title = $request->title();
        $paused = $request->paused();

        if ($title !== null) {
            $updateDetails($owned, $title, $owned->image_url);
        }

        if ($paused !== null) {
            $owned->forceFill(['active' => ! $paused])->save();
        }

        return response()->json(['product' => MobilePresenter::productDetail($owned)]);
    }

    public function destroy(Request $request, string $product): Response
    {
        $this->ownedProduct($request, $product)->delete();

        return response()->noContent();
    }

    public function destroyShop(Request $request, string $product, string $shop, RemoveTrackedShop $removeShop, WebShopDiscovery $discovery): JsonResponse
    {
        $owned = $this->ownedProduct($request, $product);
        $tracked = $owned->shops()->whereKey($shop)->first();

        if (! $tracked instanceof Shop) {
            throw ExtensionError::of(ExtensionErrorCode::NotFound, __('That shop is not on this product.'));
        }

        $removeShop($owned, $tracked);
        $discovery->requeueIfStale($owned);

        return response()->json(['product' => MobilePresenter::productDetail($owned)]);
    }
}

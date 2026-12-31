<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Products\CategoriseProduct;
use App\Actions\Products\SaveAlert;
use App\Actions\Products\UpdateProductDetails;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\UpdateProductRequest;
use App\Http\Web\AlertFormPresenter;
use App\Http\Web\ProductFormPresenter;
use App\Models\Product;
use App\Services\ShopDiscovery\WebShopDiscovery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Everything about a product except its shops: what it is called, which image
 * represents it, and when it should alert.
 *
 * The shops have their own controls on the product page, because adding one
 * costs a live fetch and this form does not.
 */
final class EditProductController extends Controller
{
    use ReadsOwnAccount;

    public function edit(Request $request, string $product, AlertFormPresenter $alert): Response
    {
        $user = $this->user($request);
        $product = $this->ownProduct($request, $product);

        return Inertia::render('products/edit', [
            'title' => __('Edit product'),
            ...ProductFormPresenter::forEdit($product, $user),
            'alert' => static fn (): array => $alert->forEdit($product, $user),
        ]);
    }

    public function update(UpdateProductRequest $request, string $product, SaveAlert $saveAlert, WebShopDiscovery $discovery): RedirectResponse
    {
        $product = $this->ownProduct($request, $product);
        $input = $request->safe();
        $alert = $request->alert($this->user($request), $product);
        $alertValues = $alert->valuesFor($product);
        $currency = $input->string('currency')->toString();
        // The currency decides which shops vote on the comparison unit, so a
        // new one can move the unit, the winner and the target under it.
        $isCurrencyChanged = $product->currency !== $currency;

        self::fillCategory($product, $request);
        UpdateProductDetails::fill($product, $input->string('title')->toString(), $input->nullableString('image_url'));
        $product->forceFill([
            'currency' => $currency,
            'active' => $input->boolean('active'),
            'price_display' => $request->priceDisplay(),
        ]);

        // One transaction, so the details never save without the alerts.
        DB::transaction(static function () use ($product, $saveAlert, $alert, $alertValues): void {
            $product->save();
            $saveAlert($product, $alertValues, $alert->suggestedTarget);
        });

        if ($isCurrencyChanged) {
            $product->refresh()->recomputeCheapestShop(sizesChanged: true);
        }

        // A new title changes what the web suggestions were checked against.
        $discovery->requeueIfStale($product);

        return redirect()->route('app.products.show', $product);
    }

    public function destroy(Request $request, string $product): RedirectResponse
    {
        $this->ownProduct($request, $product)->delete();

        return redirect()->route('app.products.index');
    }

    private static function fillCategory(Product $product, UpdateProductRequest $request): void
    {
        if ($request->choosesCategory()) {
            CategoriseProduct::chooseByUser($product, $request->category());
        }

        // A placed product carries no suggestion; this also clears one left
        // beside a category by an older write.
        if ($request->category() !== null) {
            $product->forceFill(['suggested_category' => null]);
        }
    }
}

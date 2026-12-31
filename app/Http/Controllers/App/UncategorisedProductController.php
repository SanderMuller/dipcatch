<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Products\CategoriseProduct;
use App\Enums\ProductCategory;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\FileProductRequest;
use App\Http\Web\Toast;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Files a product without a category from the dashboard, as the person's own
 * choice.
 */
final class UncategorisedProductController extends Controller
{
    use ReadsOwnAccount;

    public function update(FileProductRequest $request, string $product): RedirectResponse
    {
        $this->file($this->ownProduct($request, $product), $request->category());

        return back();
    }

    public function acceptSuggestion(Request $request, string $product): RedirectResponse
    {
        $product = $this->ownProduct($request, $product);

        // Filed elsewhere since the page loaded: that choice stands.
        if ($product->category === null && $product->suggested_category !== null) {
            $this->file($product, $product->suggested_category);
        }

        return back();
    }

    /** As "No category" on the edit form: a choice, so the product is not asked about again. */
    public function destroy(Request $request, string $product): RedirectResponse
    {
        $product = $this->ownProduct($request, $product);

        if ($product->category === null) {
            CategoriseProduct::chooseByUser($product, category: null);
            $product->save();
        }

        return back();
    }

    private function file(Product $product, ProductCategory $category): void
    {
        CategoriseProduct::chooseByUser($product, $category);
        $product->save();

        Toast::info(__(':product is now under :category.', ['product' => $product->title, 'category' => $category->label()]));
    }
}

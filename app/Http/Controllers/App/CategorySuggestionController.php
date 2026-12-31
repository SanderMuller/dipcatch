<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Products\CategoriseProduct;
use App\Enums\CategorySource;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Web\UncategorisedProductsPresenter;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The category the AI proposes for a product it could not place on its own:
 * asked for on the edit page, and answered there or on the product page.
 */
final class CategorySuggestionController extends Controller
{
    use ReadsOwnAccount;

    /**
     * One request on the person's own click, kept on the product so the next
     * visit shows it without asking again. A Pro plan and a configured key are
     * needed; the opt-in is not, for an explicit ask.
     */
    public function store(Request $request, string $product): JsonResponse
    {
        $product = $this->ownProduct($request, $product);

        abort_unless(UncategorisedProductsPresenter::canSuggest($this->user($request)), 403);

        $message = $product->suggested_category === null ? CategoriseProduct::suggest($product) : null;
        $suggested = $product->suggested_category;

        return response()->json([
            'suggestion' => $suggested === null ? null : ['value' => $suggested->value, 'label' => $suggested->label()],
            'message' => $message,
        ]);
    }

    public function accept(Request $request, string $product): RedirectResponse
    {
        $product = $this->ownProduct($request, $product);

        if ($this->awaitsAnswer($product)) {
            CategoriseProduct::chooseByUser($product, $product->suggested_category);
            $product->save();
        }

        return back();
    }

    /**
     * A decline is a decision, the same as choosing no category: the source
     * becomes the person's, so neither the after-response sort nor the
     * backfill asks for this product again. A click on "Suggest a category"
     * still can.
     */
    public function decline(Request $request, string $product): RedirectResponse
    {
        $product = $this->ownProduct($request, $product);

        if ($this->awaitsAnswer($product)) {
            $product->forceFill(['suggested_category' => null, 'category_set_by' => CategorySource::User])->save();
        }

        return back();
    }

    private function awaitsAnswer(Product $product): bool
    {
        return $product->category === null && $product->suggested_category !== null;
    }
}

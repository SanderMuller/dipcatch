<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\LogEmptySearchRequest;
use App\Http\Requests\App\SearchAccountRequest;
use App\Http\Web\ProductPresenter;
use App\Http\Web\ShopPresenter;
use App\Models\Product;
use App\Support\AccountSearch;
use App\Support\HeadlinePrice;
use App\Support\ShopNames;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * What the command palette finds in the account. The palette filters the
 * pages itself.
 */
final class SearchController extends Controller
{
    use ReadsOwnAccount;

    public function __invoke(SearchAccountRequest $request): JsonResponse
    {
        $term = $request->safe()->nullableString('q') ?? '';
        $search = new AccountSearch($this->user($request));

        return response()->json([
            'products' => $search->products($term)->map(static function (Product $product): array {
                $headline = HeadlinePrice::of($product);
                $shop = $headline->buyableShop();

                return [
                    'id' => $product->id,
                    'title' => $product->title,
                    'image' => ProductPresenter::thumbnail($product),
                    'detail' => $shop === null ? __('No shop sells this now') : $headline->text() . ' · ' . $shop->displayName(),
                ];
            }),
            'shops' => array_map(static fn (array $shop): array => [
                ...(array) ShopPresenter::name($shop['host']),
                'isNamed' => ShopNames::of($shop['host']) !== null,
            ], $search->shops($term)),
            'categories' => $search->categories($term),
        ]);
    }

    /** The palette stayed empty for this term. */
    public function logEmpty(LogEmptySearchRequest $request): Response
    {
        new AccountSearch($this->user($request))->logEmpty($request->safe()->string('term')->toString());

        return response()->noContent();
    }
}

<?php declare(strict_types=1);

namespace App\Http\Controllers\Mobile;

use App\Actions\Products\SearchProductsByName;
use App\Enums\ExtensionErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Extension\ExtensionError;
use App\Http\Mobile\MobilePresenter;
use App\Http\Requests\Mobile\SearchProductsRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/** Products by name. A picked result sends its link to the page preview. */
final class SearchController extends Controller
{
    public function __invoke(SearchProductsRequest $request, SearchProductsByName $search): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $text = $request->searchText();

        if (mb_strlen($text) < SearchProductsRequest::MIN_LENGTH) {
            throw ExtensionError::of(ExtensionErrorCode::InvalidInput, __('Type at least 3 characters of the product name, or paste a link.'));
        }

        $results = $search($user, $text);

        if ($results->throttled) {
            throw ExtensionError::of(ExtensionErrorCode::RateLimited);
        }

        return response()->json([
            'results' => array_map(MobilePresenter::searchResult(...), $results->items),
            // bol.com did not answer, so a product missing here may still exist there.
            'incomplete' => $results->bolFailed,
        ]);
    }
}

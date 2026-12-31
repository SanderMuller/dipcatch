<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Products\SuggestAlert;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Web\AlertSuggestionPresenter;
use App\Services\TypeSafe\TypeSafeClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Asks the AI how deep the promotions of a product go, for an account with
 * the AI shop check. The page asks once per state of the product;
 * {@see SuggestAlert} caches the answer.
 */
final class AlertSuggestionController extends Controller
{
    use ReadsOwnAccount;

    public function __invoke(Request $request, string $product, SuggestAlert $suggest, AlertSuggestionPresenter $present): JsonResponse
    {
        $user = $this->user($request);
        $product = $this->ownProduct($request, $product);

        abort_unless($user->wantsShopChecks() && TypeSafeClient::configured(), 403);

        $band = $suggest->band($product);

        // From the product as it is after the ask: a shop that changed
        // meanwhile gets this answer too, not a page that never stops asking.
        return response()->json($present->of($product->refresh(), $user, $band));
    }
}

<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\PriceChangesRequest;
use App\Http\Web\PriceHistoryPresenter;
use Illuminate\Http\JsonResponse;

/**
 * The changes of a product's lowest price, for the list under its chart. Pro
 * only, and asked for when the list opens: a closed list does not build the log.
 */
final class ProductPriceChangesController extends Controller
{
    use ReadsOwnAccount;

    public function __invoke(PriceChangesRequest $request, string $product): JsonResponse
    {
        $user = $this->user($request);
        $product = $this->ownProduct($request, $product);

        abort_unless($user->entitlements()->allowsPriceChanges(), 403);

        return response()->json(PriceHistoryPresenter::changes($product, $user, $request->range(), $request->safe()->integer('limit')));
    }
}

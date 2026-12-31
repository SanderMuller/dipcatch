<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\ReviewShopsRequest;
use App\Http\Web\ShopComparisonPresenter;
use App\Http\Web\ShopPresenter;
use App\Support\DashboardSuggestions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The dashboard's review of suggested shops: it starts at the suggestion the
 * person picked and then walks the rest of the dashboard's list.
 */
final class ShopReviewController extends Controller
{
    use ReadsOwnAccount;

    /**
     * The order is the dashboard's: products as their cards appear, shops as
     * they appear in each card, starting at the chosen one. Empty when the
     * chosen suggestion is no longer on the list.
     */
    public function index(ReviewShopsRequest $request, DashboardSuggestions $suggestions): JsonResponse
    {
        $input = $request->safe();
        $productId = $input->string('product')->toString();
        $host = $input->string('host')->toString();
        $byProduct = [];

        foreach ($suggestions->forUser($this->user($request)) as $row) {
            $byProduct[$row['product']->id][] = [
                'productId' => $row['product']->id,
                'host' => $row['host'],
                'shop' => [...ShopPresenter::name($row['host']), 'name' => $row['shop']],
                'url' => $row['url'],
                'findingId' => $row['findingId'],
                'chain' => $row['chain'],
                'externalId' => $row['externalId'],
            ];
        }

        $chosen = $byProduct[$productId] ?? [];
        $first = array_find_key($chosen, static fn (array $item): bool => $item['host'] === $host);
        unset($byProduct[$productId]);

        return response()->json([
            'items' => $first === null ? [] : [...array_slice($chosen, $first), ...array_slice($chosen, 0, $first), ...array_merge(...array_values($byProduct))],
        ]);
    }

    /** As it is now: a shop added in the step before counts. A paused product has nothing to review. */
    public function show(Request $request, string $product): JsonResponse
    {
        $product = $this->ownProduct($request, $product);

        abort_unless($product->active, 404);

        return response()->json(ShopComparisonPresenter::product($product->load(['shops', 'cheapestShop'])));
    }
}

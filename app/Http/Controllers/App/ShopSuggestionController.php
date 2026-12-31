<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Suggestions\SuggestShops;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\CatalogueSuggestionRequest;
use App\Models\WebShopFinding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** "Hide for this product" on a suggested shop. */
final class ShopSuggestionController extends Controller
{
    use ReadsOwnAccount;

    public function dismiss(CatalogueSuggestionRequest $request, string $product, SuggestShops $suggest): RedirectResponse
    {
        $suggest->dismiss($this->ownProduct($request, $product), $request->chain(), $request->externalId());

        return back();
    }

    /** One that web discovery found, on this product only. */
    public function dismissFinding(Request $request, string $product, int $finding): RedirectResponse
    {
        WebShopFinding::query()
            ->where('product_id', $this->ownProduct($request, $product)->id)
            ->findOrFail($finding)
            ->update(['dismissed_at' => now()]);

        return back();
    }
}

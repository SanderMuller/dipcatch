<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\ShoppingListRequest;
use App\Http\Web\ShoppingListPresenter;
use App\Http\Web\Toast;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The account's one shopping list, grouped by the shop where each product is
 * the best buy now. Items are crossed off in the shop and stay struck through
 * until "Clear crossed off", so a mis-tap can be undone.
 * {@see ShoppingListItemController} changes one item.
 */
final class ShoppingListController extends Controller
{
    use ReadsOwnAccount;

    public function show(ShoppingListRequest $request): Response
    {
        $skip = $request->skippedHosts();

        return Inertia::render('shopping-list', [
            'title' => __('Shopping list'),
            'skip' => $skip,
            'list' => fn (): array => ShoppingListPresenter::of($this->user($request), $skip),
            'today' => now()->translatedFormat('l j F Y'),
        ]);
    }

    public function clearCrossedOff(Request $request): RedirectResponse
    {
        $cleared = Product::clearCrossedOffFor($this->user($request));

        Toast::info(trans_choice('Cleared :count item.|Cleared :count items.', $cleared, ['count' => $cleared]));

        return back();
    }
}

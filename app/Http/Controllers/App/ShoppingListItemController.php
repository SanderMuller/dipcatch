<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\CrossOffRequest;
use App\Http\Web\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * One product on the account's shopping list: from the header menu, the list
 * page, a product card and the product page.
 */
final class ShoppingListItemController extends Controller
{
    use ReadsOwnAccount;

    public function store(Request $request, string $product): RedirectResponse
    {
        $product = $this->ownProduct($request, $product);
        $product->addToShoppingList();

        Toast::info(__(':title is on your shopping list.', ['title' => $product->title]));

        return back();
    }

    public function update(CrossOffRequest $request, string $product): RedirectResponse
    {
        $this->ownProduct($request, $product)->setCrossedOff($request->safe()->boolean('crossed_off'));

        return back();
    }

    public function destroy(Request $request, string $product): RedirectResponse
    {
        $product = $this->ownProduct($request, $product);
        $product->removeFromShoppingList();

        Toast::info(__(':title is off the list.', ['title' => $product->title]));

        return back();
    }
}

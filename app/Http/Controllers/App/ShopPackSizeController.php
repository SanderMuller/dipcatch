<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Shops\SaveOwnerPackSize;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\ShopPackSizeRequest;
use App\Support\OwnerPackSizeField;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** How much is in the pack the owner buys at a shop whose page states no size. */
final class ShopPackSizeController extends Controller
{
    use ReadsOwnAccount;

    public function __invoke(ShopPackSizeRequest $request, string $product, string $shop, SaveOwnerPackSize $save): RedirectResponse
    {
        $product = $this->ownProduct($request, $product);
        $shop = $this->ownShop($product, $shop);
        $size = $request->safe();
        $text = OwnerPackSizeField::text($size->nullableString('amount'), $size->nullableString('unit'), 'amount');

        $save($product, $shop->id, $text, 'amount');

        Inertia::flash('message', $text === '' ? __('Your size removed.') : __('Size saved.'));

        return back();
    }
}

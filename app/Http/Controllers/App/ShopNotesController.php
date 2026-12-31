<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\ShopNotesRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** Private to the owner: shipping limits, coupons, payment quirks. */
final class ShopNotesController extends Controller
{
    use ReadsOwnAccount;

    public function __invoke(ShopNotesRequest $request, string $product, string $shop): RedirectResponse
    {
        $notes = trim($request->safe()->nullableString('notes') ?? '');

        $this->ownShop($this->ownProduct($request, $product), $shop)->update(['notes' => $notes === '' ? null : $notes]);

        Inertia::flash('message', __('Notes saved'));

        return back();
    }
}

<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\TrackingRequest;
use Illuminate\Http\RedirectResponse;

/** Pauses and resumes the checks of a product. */
final class ProductTrackingController extends Controller
{
    use ReadsOwnAccount;

    public function __invoke(TrackingRequest $request, string $product): RedirectResponse
    {
        $this->ownProduct($request, $product)
            ->forceFill(['active' => $request->safe()->boolean('active')])
            ->save();

        return back();
    }
}

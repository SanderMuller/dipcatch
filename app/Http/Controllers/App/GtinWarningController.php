<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Hides the article-number warning until a shop brings another number. */
final class GtinWarningController extends Controller
{
    use ReadsOwnAccount;

    public function __invoke(Request $request, string $product): RedirectResponse
    {
        $product = $this->ownProduct($request, $product);
        $product->forceFill(['gtin_warning_hidden_for' => $product->gtinWarningKey()])->save();

        return back();
    }
}

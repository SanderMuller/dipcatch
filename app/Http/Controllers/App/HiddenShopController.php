<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Suggestions\SuggestShops;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\HideShopRequest;
use App\Http\Web\Toast;
use App\Models\HiddenShop;
use Illuminate\Http\RedirectResponse;

/**
 * "Don't suggest {shop}" on a list of suggested shops, with Undo in the
 * toast. It hides suggestions only; shops the person tracks keep working.
 */
final class HiddenShopController extends Controller
{
    use ReadsOwnAccount;

    public function __construct(private readonly SuggestShops $suggest) {}

    public function store(HideShopRequest $request): RedirectResponse
    {
        $host = $request->host();
        $label = HiddenShop::hide($this->user($request), $host);
        $this->suggest->forgetSuggestions();

        Toast::withAction(__(':shop won’t be suggested again.', ['shop' => $label]), __('Undo'), 'delete', route('app.hidden-shops.destroy'), ['host' => $host]);

        return back();
    }

    public function destroy(HideShopRequest $request): RedirectResponse
    {
        HiddenShop::showAgain($this->user($request), $request->host());
        $this->suggest->forgetSuggestions();

        return back();
    }
}

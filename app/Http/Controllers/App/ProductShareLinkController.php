<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\ShareLinkRequest;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder as EloquentQueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * The public link of a product: create, replace or withdraw it.
 *
 * Every write is an atomic conditional UPDATE against the link the page last
 * showed, not a read-then-write. Two tabs on the same product would otherwise
 * overwrite each other, and the loser would hand out a URL that had already
 * stopped working.
 */
final class ProductShareLinkController extends Controller
{
    use ReadsOwnAccount;

    public function store(Request $request, string $product): RedirectResponse
    {
        $product = $this->ownProduct($request, $product);

        if (! $this->user($request)->entitlements()->allowsSharing()) {
            return $this->say(__('Public sharing is part of Pro.'));
        }

        $created = Product::query()
            ->whereKey($product->getKey())
            ->whereNull('share_slug')
            ->update(['share_slug' => Str::random(32)]);

        return $this->say($created === 0 ? __('This product was already shared in another tab.') : __('Public link created.'));
    }

    public function update(ShareLinkRequest $request, string $product): RedirectResponse
    {
        // Conditional on the link the page showed rather than on "still
        // shared": a stop-then-share elsewhere has already issued a new URL,
        // and replacing would silently revoke it. It also needs a link to
        // replace: a first one is part of Pro.
        $replaced = $this->shared($request, $product)->update(['share_slug' => Str::random(32)]);

        return $this->say($replaced === 0 ? __('The link changed in another tab, so nothing was rotated.') : __('Public link replaced. The old one stops working now.'));
    }

    public function destroy(ShareLinkRequest $request, string $product): RedirectResponse
    {
        $withdrawn = $this->shared($request, $product)->update(['share_slug' => null]);

        return $this->say($withdrawn === 0 ? __('The link changed in another tab, so nothing was withdrawn.') : __('Public sharing stopped. The link now returns a 404.'));
    }

    /**
     * @return EloquentQueryBuilder<Product>
     */
    private function shared(ShareLinkRequest $request, string $product): EloquentQueryBuilder
    {
        return Product::query()
            ->whereKey($this->ownProduct($request, $product)->getKey())
            ->where('share_slug', Str::afterLast($request->safe()->string('url')->toString(), '/'));
    }

    private function say(string $message): RedirectResponse
    {
        Inertia::flash('message', $message);

        return back();
    }
}

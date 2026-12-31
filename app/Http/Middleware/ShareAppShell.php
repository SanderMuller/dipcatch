<?php declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Web\Data\Bell;
use App\Http\Web\Data\ProPitch;
use App\Http\Web\Data\ShoppingMenu;
use App\Http\Web\ShellPresenter;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * What the signed-in layout shows on every page. Closures, so a partial
 * reload works out only what it asked for.
 */
final class ShareAppShell
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            Inertia::share([
                'proPitch' => static fn (): ?ProPitch => ShellPresenter::proPitch($user),
                'aiOffer' => static fn (): ?array => ShellPresenter::aiOffer($user),
                'bell' => static fn (): Bell => ShellPresenter::bell($user),
                'shoppingMenu' => static fn (): ShoppingMenu => ShellPresenter::shoppingMenu($user),
                'affiliateShops' => ShellPresenter::affiliateShops(...),
            ]);
        }

        $response = $next($request);

        // The page holds the account's data in full. Kept by the browser, "Back"
        // could still show it once the session ended.
        if (! $response->headers->hasCacheControlDirective('max-age')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}

<?php declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Mobile\AppSignIn;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows the consent screen on every sign-in from the DipCatch app. Passport
 * skips it for an account that already has a token, and the app's redirect
 * uses a custom scheme that another app on the phone can claim as well: that
 * app would then get a code without the person tapping anything.
 */
final class RequireConsentForMobileApp
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('passport.authorizations.authorize') && AppSignIn::startedBy($request)) {
            $prompt = $request->query->all()['prompt'] ?? null;

            // `none` would make Passport ignore `consent`.
            $kept = array_diff(is_string($prompt) ? explode(' ', $prompt) : [], ['', 'none', 'consent']);

            $request->query->set('prompt', implode(' ', [...$kept, 'consent']));
        }

        /** @var Response */
        return $next($request);
    }
}

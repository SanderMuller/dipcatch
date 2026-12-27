<?php declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Laravel\Passport\AccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a request that `auth:api` let in on the website's session. Passport
 * hands any signed-in browser a cookie for it that passes every scope check
 * and keeps working after "sign out everywhere". The app's API also deletes an
 * account without asking for the password.
 */
final class RequireAppToken
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->currentAccessToken() instanceof AccessToken) {
            throw new AuthenticationException();
        }

        /** @var Response */
        return $next($request);
    }
}

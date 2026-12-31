<?php declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Corrects what a middleware answers to a request the page sends in the
 * background. It runs around `auth`, `password.confirm` and the session
 * check, which refuse a request before {@see HandleInertiaRequests} sees it.
 */
final class AnswerBackgroundRequests
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->inertia()) {
            return $response;
        }

        // Nobody asked for this one: a timer sent it, `timedRequest` in
        // `failures.ts`. Followed, the redirect or the reload for a new version
        // would throw away what the person is typing.
        if ($request->hasHeader('X-Timed-Request') && ($response->isRedirection() || $response->getStatusCode() === Response::HTTP_CONFLICT)) {
            return new HttpResponse(status: Response::HTTP_UNAUTHORIZED);
        }

        // After a 302 the browser repeats a PUT, PATCH or DELETE on the page it
        // is sent to.
        if ($response->getStatusCode() === Response::HTTP_FOUND && in_array($request->getMethod(), ['PUT', 'PATCH', 'DELETE'], strict: true)) {
            $response->setStatusCode(Response::HTTP_SEE_OTHER);
        }

        return $response;
    }
}

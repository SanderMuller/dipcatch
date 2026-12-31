<?php declare(strict_types=1);

namespace App\Http\Mobile;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Http\Responses\LogoutResponse as FortifyLogoutResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logging out during a sign-in the DipCatch app started goes back to that
 * sign-in, so the person can use another account. The session is already gone
 * here, so the verify-email page posts the URL along.
 */
final readonly class LogoutResponse implements LogoutResponseContract
{
    public const string FIELD = 'app_sign_in';

    public function __construct(private FortifyLogoutResponse $default) {}

    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        // The next page React renders makes the pages of this session unreadable in the browser's history.
        Inertia::clearHistory();

        $url = $request->wantsJson() ? null : AppSignIn::authorizeUrl($request->request->all()[self::FIELD] ?? null);

        return $url === null ? $this->default->toResponse($request) : redirect($url);
    }
}

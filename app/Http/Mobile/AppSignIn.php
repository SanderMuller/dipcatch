<?php declare(strict_types=1);

namespace App\Http\Mobile;

use App\Models\OAuthClient;
use Illuminate\Http\Request;

/**
 * Recognises a sign-in the DipCatch app started. Google Play forbids a way
 * from the app to a page that sells Pro through Stripe, so the sign-in pages
 * show no link to the home page while one is under way.
 */
final class AppSignIn
{
    /** The URL a visitor returns to after signing in, when the app sent them. */
    public static function pendingUrl(): ?string
    {
        return self::authorizeUrl(session('url.intended'));
    }

    /**
     * The given authorize URL on this app's own address, or null when it is not
     * the DipCatch app's. Only the query is taken over, so a URL from a form
     * can never send anyone to another site.
     */
    public static function authorizeUrl(mixed $url): ?string
    {
        $authorize = route('passport.authorizations.authorize');

        if (! is_string($url) || parse_url($url, PHP_URL_PATH) !== parse_url($authorize, PHP_URL_PATH)) {
            return null;
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return self::isAppClient($query['client_id'] ?? null)
            ? $authorize . '?' . http_build_query($query)
            : null;
    }

    /** Whether an authorize request names the app's client. */
    public static function startedBy(Request $request): bool
    {
        return self::isAppClient($request->query->all()['client_id'] ?? null);
    }

    /** Ignores case: Passport finds the same client by its id in capitals. */
    private static function isAppClient(mixed $clientId): bool
    {
        $appClientId = OAuthClient::mobileClientId();

        return $appClientId !== null
            && is_string($clientId)
            && strcasecmp($clientId, $appClientId) === 0;
    }
}

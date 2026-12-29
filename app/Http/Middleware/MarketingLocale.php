<?php declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\MarketingUrl;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\ValidationException;
use SanderMuller\FluentValidation\FluentRule;
use Symfony\Component\HttpFoundation\Response;
use UnexpectedValueException;

/**
 * Sets the locale of a public marketing page from its route: `/pricing` is
 * English and `/nl/prijzen` is Dutch, whatever `Accept-Language` says. Each
 * address renders one stable page for crawlers, caches and humans. Nothing is
 * written to the session or a cookie.
 *
 * `?lang=` chose the language until the Dutch pages got their own addresses.
 * Those links are still out there, so they redirect to the page they meant.
 *
 * The previous locale is restored in a `finally` block, so a Dutch request
 * cannot leak `nl` into the next request served by the same Octane worker,
 * not even when the request threw.
 */
final class MarketingLocale
{
    /** The locales the marketing pages are published in. */
    public const array LOCALES = ['en', 'nl'];

    /**
     * The locale an old `?lang=` link asks for, or null when it asks for none.
     *
     * A value that is not a published locale (`?lang=fr`, `?lang=<script>`,
     * `?lang[]=nl`) is treated as absent, so it never reaches the page.
     */
    public static function requested(Request $request): ?string
    {
        try {
            $validated = $request->validate([
                'lang' => FluentRule::string()->nullable()->in(self::LOCALES),
            ]);
        } catch (ValidationException) {
            return null;
        }

        $lang = $validated['lang'] ?? null;

        return is_string($lang) ? $lang : null;
    }

    public function handle(Request $request, Closure $next, string $locale = 'en'): Response
    {
        if (self::requested($request) !== null) {
            return redirect()->to(MarketingUrl::withoutLangQuery($request, MarketingUrl::page(), MarketingUrl::params()), 301);
        }

        $previous = App::getLocale();

        App::setLocale($locale);

        try {
            $response = $next($request);

            if (! $response instanceof Response) {
                throw new UnexpectedValueException('Marketing route middleware expects a Response.');
            }

            return $response;
        } finally {
            App::setLocale($previous);
        }
    }
}

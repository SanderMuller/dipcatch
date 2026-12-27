<?php declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers the DipCatch app in the phone's language, English when that is not
 * one DipCatch speaks. Restored afterwards for the same reason as in
 * {@see MarketingLocale}: the next request can share this Octane worker.
 */
final class MobileLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $previous = App::getLocale();

        App::setLocale($request->getPreferredLanguage(MarketingLocale::LOCALES) ?? MarketingLocale::LOCALES[0]);

        try {
            /** @var Response */
            return $next($request);
        } finally {
            App::setLocale($previous);
        }
    }
}

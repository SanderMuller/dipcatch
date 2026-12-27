<?php declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\ExtensionErrorCode;
use App\Http\Extension\ExtensionError;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses an installed app that is too old for this API. The app sends
 * `X-DipCatch-App: android/1.4.0/27`; the last part is the version code. A
 * request without a readable header passes, because it says nothing about age.
 */
final class RequireSupportedApp
{
    public const string HEADER = 'X-DipCatch-App';

    public function handle(Request $request, Closure $next): Response
    {
        $matched = preg_match('~^[a-z]+/[^/]+/(\d{1,10})$~', (string) $request->header(self::HEADER), $parts);

        if ($matched === 1 && (int) $parts[1] < Config::integer('dipcatch.mobile.minimum_version_code')) {
            throw ExtensionError::of(ExtensionErrorCode::AppOutdated);
        }

        /** @var Response */
        return $next($request);
    }
}

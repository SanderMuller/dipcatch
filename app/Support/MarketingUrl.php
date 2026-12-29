<?php declare(strict_types=1);

namespace App\Support;

use App\Http\Middleware\MarketingLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * The address of a marketing page in each language.
 *
 * A page is known by the name of its English route, `pricing`. The Dutch page
 * is the route of the same name behind `nl.`, with a Dutch path:
 * `/nl/prijzen`. Every link, canonical, hreflang and sitemap entry comes from
 * here, so they cannot disagree about where a page lives.
 */
final class MarketingUrl
{
    private const string DUTCH_PREFIX = 'nl.';

    /**
     * @param  array<string, string>  $params  Route parameters as the English route takes them, plus any query values.
     * @param  string|null  $locale  The language of the page, or null for the one being rendered.
     */
    public static function to(string $page, array $params = [], ?string $locale = null): string
    {
        $locale ??= App::getLocale();

        if ($page === 'use-case' && isset($params['slug'])) {
            $params['slug'] = UseCases::localSlug($params['slug'], $locale);
        }

        return route($locale === 'nl' ? self::DUTCH_PREFIX . $page : $page, $params);
    }

    /**
     * The page being shown, in the given language or in its own.
     *
     * @param  array<string, string>  $query
     */
    public static function current(?string $locale = null, array $query = []): string
    {
        return self::to(self::page(), [...self::params(), ...$query], $locale);
    }

    /**
     * The English route name of the page being shown, or `home` when it is
     * not a page that exists in both languages.
     */
    public static function page(): string
    {
        $name = Str::chopStart(request()->route()?->getName() ?? '', self::DUTCH_PREFIX);

        return Route::has(self::DUTCH_PREFIX . $name) ? $name : 'home';
    }

    /**
     * The address an old `?lang=` link moved to: the page in the language it
     * asked for, with the rest of its query kept.
     *
     * @param  array<string, string>  $params
     */
    public static function withoutLangQuery(Request $request, string $page, array $params = []): string
    {
        $url = self::to($page, $params, MarketingLocale::requested($request));
        $query = parse_url($request->fullUrlWithoutQuery('lang'), PHP_URL_QUERY);

        return is_string($query) && $query !== '' ? $url . '?' . $query : $url;
    }

    /**
     * Only the parameters the URI declares: `Route::view()` registers `view`
     * and `status` as route defaults, and `parameters()` hands those back too.
     *
     * @return array<string, string>
     */
    public static function params(): array
    {
        $route = request()->route();

        if ($route === null) {
            return [];
        }

        $declared = $route->parameterNames();
        $params = [];

        foreach ($route->parameters() as $name => $value) {
            if (is_string($name) && is_string($value) && in_array($name, $declared, strict: true)) {
                $params[$name] = $value;
            }
        }

        if (isset($params['slug']) && self::page() === 'use-case') {
            $params['slug'] = UseCases::fromLocalSlug($params['slug']);
        }

        return $params;
    }
}

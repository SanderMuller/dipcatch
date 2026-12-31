<?php declare(strict_types=1);

namespace App\Analytics\Http;

use App\Analytics\Contracts\ResolvesCountry;
use App\Analytics\Contracts\ResolvesSection;
use App\Analytics\Contracts\TrackableUser;
use App\Analytics\DailySalt;
use App\Analytics\Models\PageView;
use App\Analytics\SignupSource;
use App\Analytics\UserAgent;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use SanderMuller\FluentValidation\FluentRule;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use UnexpectedValueException;

/**
 * Counts a page load without JavaScript or a stored IP address. Only a guest
 * in a country listed under `analytics.visitor_cookie` gets a cookie, and only
 * while that switch is on.
 *
 * `handle()` decides and collects the values once the response exists, and
 * keeps them on the request. `terminate()` writes the row after the response
 * went out. The middleware itself holds no state, so Octane cannot carry a
 * value from one request into the next.
 */
final class RecordPageView
{
    public const string ATTRIBUTE = 'analytics.page_view';

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if (! config()->boolean('analytics.enabled', true)) {
            return $response;
        }

        try {
            $route = $request->route();

            if (! $route instanceof Route || ! $this->counts($request, $response, $route)) {
                return $response;
            }

            $values = $this->values($request, $route, $response);
            $this->rememberSignupSource($request, $values);
            $request->attributes->set(self::ATTRIBUTE, $this->withoutCampaignForCookieVisitor($values));
        } catch (Throwable $e) {
            report($e);
        }

        return $response;
    }

    public function terminate(Request $request): void
    {
        $values = $request->attributes->get(self::ATTRIBUTE);

        if (! is_array($values)) {
            return;
        }

        try {
            PageView::query()->insert($values);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function counts(Request $request, Response $response, Route $route): bool
    {
        if (self::hasObjected($request)) {
            return false;
        }

        if (! $request->isMethod('GET') || $this->isPrefetch($request)) {
            return false;
        }

        if ($response->getStatusCode() !== 200) {
            return false;
        }

        if (! $this->isPage($request, $response)) {
            return false;
        }

        $name = $route->getName();

        if ($name !== null && Str::is($this->stringList('analytics.excluded_routes'), $name)) {
            return false;
        }

        return ! UserAgent::isBot($request->userAgent());
    }

    /**
     * An HTML document, or the page an Inertia visit asks for as JSON. A
     * partial reload, and the visit back to the same page after a change or a
     * filter, refresh a page that was counted already. A page the browser had
     * loaded before the click was a prefetch: `earlyPages.ts` reports it with
     * a partial reload once it is open.
     */
    private function isPage(Request $request, Response $response): bool
    {
        if ($response->headers->has('X-Inertia')) {
            if ($request->headers->has('X-Opened-Early-Page')) {
                return true;
            }

            return ! $request->headers->has('X-Inertia-Partial-Component')
                && Request::create((string) $request->headers->get('Referer', ''))->getPathInfo() !== $request->getPathInfo();
        }

        return str_starts_with(strtolower((string) $response->headers->get('Content-Type', '')), 'text/html');
    }

    /**
     * The visitor asked not to be counted, with the objection cookie or a
     * Global Privacy Control signal. Holds whether or not the cookie switch is on.
     */
    public static function hasObjected(Request $request): bool
    {
        return self::hasObjectionCookie($request) || self::sendsGlobalPrivacyControl($request);
    }

    public static function hasObjectionCookie(Request $request): bool
    {
        return $request->cookie(config()->string('analytics.visitor_cookie.objection_name')) !== null;
    }

    public static function sendsGlobalPrivacyControl(Request $request): bool
    {
        return trim((string) $request->headers->get('Sec-GPC', '')) === '1';
    }

    private function isPrefetch(Request $request): bool
    {
        return array_any(['Sec-Purpose', 'Purpose', 'X-Purpose', 'X-Moz'], fn (string $header): bool => str_contains(strtolower((string) $request->headers->get($header, '')), 'prefetch'));
    }

    /**
     * @return array<string, mixed>
     */
    private function values(Request $request, Route $route, Response $response): array
    {
        $now = now()->toImmutable();
        $user = $request->user();
        $userAgent = (string) $request->userAgent();
        $utm = $this->utmValues($request);
        $country = $this->resolver('analytics.country_resolver', ResolvesCountry::class)->country($request);

        return [
            PageView::VIEWED_AT => $now,
            PageView::SECTION => $this->resolver('analytics.section_resolver', ResolvesSection::class)->section($request)->value,
            PageView::ROUTE_NAME => $this->limit($route->getName(), 120),
            PageView::PATH => $this->limit($this->path($request, $route), 255) ?? '/',
            PageView::REFERRER_HOST => $this->referrerHost($request),
            PageView::UTM_SOURCE => $utm['utm_source'],
            PageView::UTM_MEDIUM => $utm['utm_medium'],
            PageView::UTM_CAMPAIGN => $utm['utm_campaign'],
            PageView::COUNTRY => $country,
            PageView::DEVICE => UserAgent::device($userAgent)->value,
            PageView::IS_AUTHENTICATED => $user !== null,
            PageView::USER_ID => $this->linkedUserId($user),
            PageView::VISITOR_HASH => DailySalt::visitorHash($now, (string) $request->ip(), $userAgent, config()->string('app.url', '')),
            PageView::VISITOR_ID => $user === null ? $this->visitorId($request, $response, $country) : null,
        ];
    }

    /**
     * The CNIL's consent exemption for audience measurement asks that no
     * campaign identifier from the URL is collected, so a row that carries a
     * visitor id stores no UTM values.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function withoutCampaignForCookieVisitor(array $values): array
    {
        if ($values[PageView::VISITOR_ID] === null) {
            return $values;
        }

        return [...$values, PageView::UTM_SOURCE => null, PageView::UTM_MEDIUM => null, PageView::UTM_CAMPAIGN => null];
    }

    /**
     * The keyed hash of the guest's visitor cookie. A missing or invalid
     * cookie gets a new value on the response. One that is present is never
     * set again, so its lifetime is never extended.
     */
    private function visitorId(Request $request, Response $response, ?string $country): ?string
    {
        if (! config()->boolean('analytics.visitor_cookie.enabled') || $country === null || ! in_array($country, config()->array('analytics.visitor_cookie.countries'), strict: true)) {
            return null;
        }

        $name = config()->string('analytics.visitor_cookie.name');
        $value = $request->cookie($name);

        if (! is_string($value) || preg_match('/^[a-f0-9]{64}$/', $value) !== 1) {
            $value = bin2hex(random_bytes(32));

            $response->headers->setCookie(Cookie::create(
                $name,
                $value,
                now()->addDays(config()->integer('analytics.visitor_cookie.lifetime_days', 395)),
                '/',
                null,
                $request->isSecure(),
                true,
                false,
                Cookie::SAMESITE_LAX,
            ));
        }

        return substr(hash_hmac('sha256', $value, config()->string('app.key')), 0, 32);
    }

    /**
     * The real path only for routes listed as public; otherwise the route's
     * URI template, so a token or record id in the path is never stored.
     */
    private function path(Request $request, Route $route): string
    {
        $name = $route->getName();
        $isPublic = $name !== null && in_array($name, $this->stringList('analytics.public_path_routes'), strict: true);
        $path = $isPublic ? $request->path() : $route->uri();

        return '/' . trim($path, '/');
    }

    private function referrerHost(Request $request): ?string
    {
        $referrer = $request->headers->get('Referer');

        if (! is_string($referrer) || $referrer === '') {
            return null;
        }

        $host = parse_url($referrer, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return null;
        }

        $host = $this->withoutWww(strtolower($host));

        if ($host === $this->withoutWww(strtolower($request->getHost()))) {
            return null;
        }

        return $this->limit($host, 120);
    }

    private function withoutWww(string $host): string
    {
        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    /**
     * The UTM values that are plain strings; an array such as
     * `utm_source[]=x` fails validation and is dropped.
     *
     * @return array{utm_source: ?string, utm_medium: ?string, utm_campaign: ?string}
     */
    private function utmValues(Request $request): array
    {
        $keys = ['utm_source', 'utm_medium', 'utm_campaign'];
        $valid = Validator::make(
            $request->query->all(),
            array_fill_keys($keys, FluentRule::string()->nullable()),
        )->valid();

        $value = fn (string $key): ?string => isset($valid[$key]) && is_string($valid[$key]) ? $this->limit(trim($valid[$key]), 100) : null;

        return [
            'utm_source' => $value('utm_source'),
            'utm_medium' => $value('utm_medium'),
            'utm_campaign' => $value('utm_campaign'),
        ];
    }

    private function limit(?string $value, int $length): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return mb_substr($value, 0, $length);
    }

    private function linkedUserId(?Authenticatable $user): int|string|null
    {
        if (! $user instanceof TrackableUser || ! $user->allowsUsageTracking()) {
            return null;
        }

        $id = $user->getAuthIdentifier();

        return is_int($id) || is_string($id) ? $id : null;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function rememberSignupSource(Request $request, array $values): void
    {
        if ($request->user() !== null || ! $request->hasSession()) {
            return;
        }

        $key = config()->string('analytics.signup_source_session_key', 'signup_source');
        $session = $request->session();

        if ($session->has($key)) {
            return;
        }

        $source = SignupSource::fromArray($values);

        if (! $source->isEmpty()) {
            $session->put($key, $source->toArray());
        }
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $contract
     * @return T
     */
    private function resolver(string $configKey, string $contract): object
    {
        $resolver = app(config()->string($configKey));

        if (! $resolver instanceof $contract) {
            throw new UnexpectedValueException($configKey . ' must name a ' . $contract . '.');
        }

        return $resolver;
    }

    /**
     * @return list<string>
     */
    private function stringList(string $key): array
    {
        return array_values(array_filter(config()->array($key, []), is_string(...)));
    }
}

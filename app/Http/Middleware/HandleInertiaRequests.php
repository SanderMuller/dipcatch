<?php declare(strict_types=1);

namespace App\Http\Middleware;

use App\Billing\BillingGate;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Config;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * For every page React renders: the app, the settings and the sign-in pages.
 * What only the signed-in shell shows is in {@see ShareAppShell}.
 */
final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function __construct(private readonly Router $router) {}

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'appName' => Config::string('app.name'),
            // Always, also on a partial reload: signing in renews the token, and
            // the plain HTML forms (sign out, checkout) send this one.
            'csrfToken' => Inertia::always(csrf_token(...)),
            'auth' => fn (): array => ['user' => $this->user($request)],
        ];
    }

    /**
     * An Inertia visit follows a redirect in the background, and shows whatever
     * comes back as an error when that is no Inertia page. A redirect to
     * Stripe, to the marketing site or to `/admin` is therefore sent to the
     * browser as a new address to open.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = parent::handle($request, $next);

        if ($request->inertia() && $response instanceof RedirectResponse && ! $this->leadsToInertiaPage($request, $response->getTargetUrl())) {
            return Inertia::location($response->getTargetUrl());
        }

        return $response;
    }

    private function leadsToInertiaPage(Request $request, string $url): bool
    {
        $target = Request::create($url);

        if ($target->getSchemeAndHttpHost() !== $request->getSchemeAndHttpHost()) {
            return false;
        }

        try {
            $route = $this->router->getRoutes()->match($target);
        } catch (HttpException) {
            return false;
        }

        return in_array(self::class, $this->router->gatherRouteMiddleware($route), strict: true);
    }

    /**
     * @return array{name: string, email: string, initials: string, isAdmin: bool, isPro: bool, canUpgrade: bool, needsTimezone: bool}|null
     */
    private function user(Request $request): ?array
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return null;
        }

        $isPro = $user->isPro();

        return [
            'name' => $user->name,
            'email' => $user->email,
            'initials' => $user->initials(),
            'isAdmin' => $user->is_admin,
            'isPro' => $isPro,
            // Only for someone who can buy it now.
            'canUpgrade' => ! $isPro && ! $user->hasLivePlaySubscription() && BillingGate::isOpen(),
            'needsTimezone' => $user->timezone_detected_at === null,
        ];
    }
}

<?php declare(strict_types=1);

namespace App\Providers;

use App\Actions\Products\SearchProductsByName;
use App\Actions\Suggestions\SuggestShops;
use App\Analytics\Listeners\StoreSignupSource;
use App\Billing\StripeTax;
use App\Health\AdapterCanaryCheck;
use App\Health\BillingConfigurationCheck;
use App\Health\CheckjebonFreshnessCheck;
use App\Health\LastSuccessfulScrapeCheck;
use App\Health\SessionDriverCheck;
use App\Health\StripeWebhookSecretCheck;
use App\Http\Extension\ExtensionScope;
use App\Http\Middleware\LogSlowRequests;
use App\Http\Mobile\MobileScope;
use App\Models\OAuthClient;
use App\PriceAdapters\AdapterResolver;
use App\PriceAdapters\ShopAdapter;
use App\Services\Offers\DekaMarktUpcomingOffers;
use App\Services\Offers\DirkUpcomingOffers;
use App\Services\Offers\JumboUpcomingPromotion;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\ParallelTesting;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Cashier\Cashier;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Passport;
use Livewire\Livewire;
use SocialiteProviders\Apple\Provider as AppleProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;
use Spatie\CpuLoadHealthCheck\CpuLoadCheck;
use Spatie\Health\Checks\Checks\CacheCheck;
use Spatie\Health\Checks\Checks\DatabaseCheck;
use Spatie\Health\Checks\Checks\DebugModeCheck;
use Spatie\Health\Checks\Checks\EnvironmentCheck;
use Spatie\Health\Checks\Checks\ScheduleCheck;
use Spatie\Health\Checks\Checks\UsedDiskSpaceCheck;
use Spatie\Health\Facades\Health;
use Spatie\LaravelTypeScriptTransformer\TypeScriptTransformerApplicationServiceProvider;
use Spatie\SecurityAdvisoriesHealthCheck\SecurityAdvisoriesCheck;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The package is a development one, so its class is not there in production.
        if ($this->app->runningInConsole() && class_exists(TypeScriptTransformerApplicationServiceProvider::class)) {
            $this->app->register(TypeScriptServiceProvider::class);
        }

        // One suggestion computation per request: the product page renders
        // the suggestions component twice, and the catalogue scan is the
        // expensive part.
        $this->app->scoped(SuggestShops::class);

        // Fresh chains and the pg_trgm check, read once per request.
        $this->app->scoped(SearchProductsByName::class);

        // Bound so the container injects them: the adapters take them as
        // optional, and an unbound optional class gets its default of null.
        $this->app->singleton(DirkUpcomingOffers::class);
        $this->app->singleton(DekaMarktUpcomingOffers::class);
        $this->app->singleton(JumboUpcomingPromotion::class);

        $this->app->singleton(function (): AdapterResolver {
            /** @var list<class-string<ShopAdapter>> $classes */
            $classes = (array) config('dipcatch.adapters', []);

            return new AdapterResolver(array_map(
                function (string $class): ShopAdapter {
                    $instance = $this->app->make($class);
                    assert($instance instanceof ShopAdapter);

                    return $instance;
                },
                $classes,
            ));
        });
    }

    public function boot(): void
    {
        $this->configureDefaults();
        $this->registerHealthChecks();
        $this->configureBilling();
        $this->registerSocialiteProviders();
        $this->registerAnalytics();
        LogSlowRequests::listen();

        // Livewire re-applies only listed middleware to its update requests.
        // The admin panel is Livewire. Without this, its components stay
        // callable by an account whose email address is no longer verified.
        Livewire::addPersistentMiddleware([EnsureEmailIsVerified::class]);

        $this->isolateParallelTestProcesses();

        Gate::define('viewQueueInsights', static fn (): bool => app()->isLocal());

        Gate::define('retryFailedJobs', static fn (): bool => app()->isLocal());
    }

    /**
     * Give each parallel test worker its own Redis keyspace.
     *
     * The database is already per worker (Laravel appends the token), but
     * Redis is one shared server, and the throttle middleware drives it
     * directly. Two workers hitting the same limiter key make one of them
     * fail with 429 for a reason that has nothing to do with its own test.
     *
     * Applied per test case, not per process: a worker builds a fresh
     * application for each test, which reloads config from the files and
     * from an environment repository that is already fixed. Both a
     * `setUpProcess` `config()` call and an environment write are gone by
     * the time the test runs — `tests/Feature/ParallelIsolationTest.php`
     * asserts the prefix that actually reaches a booted worker.
     */
    protected function isolateParallelTestProcesses(): void
    {
        if (! $this->app->runningUnitTests()) {
            return;
        }

        ParallelTesting::setUpTestCase(static function (int $token): void {
            config()->set('database.redis.options.prefix', "dipcatch-test-{$token}-");
        });
    }

    /**
     * Apple is not one of Socialite's built-in drivers. The package ships it
     * as an extension that registers itself on this event, which Socialite
     * fires the first time a driver is resolved. Google needs nothing here.
     */
    /**
     * Both registration paths, Fortify and social login, fire `Registered`,
     * so this one listener stores the signup source for either.
     */
    protected function registerAnalytics(): void
    {
        Event::listen(Registered::class, StoreSignupSource::class);
    }

    protected function registerSocialiteProviders(): void
    {
        Event::listen(function (SocialiteWasCalled $event): void {
            $event->extendSocialite('apple', AppleProvider::class);
        });
    }

    protected function configureBilling(): void
    {
        // Keep Pro through Stripe's dunning retries: a declined card is
        // usually an expired card, not a decision to stop paying. Stripe
        // ends the subscription when the retries run out, and that does
        // drop the account.
        Cashier::keepPastDueSubscriptionsActive();

        // Stripe Tax works out the VAT per customer location and adds the
        // reverse charge for an EU business that gives a valid VAT number.
        // Off until Stripe Tax is switched on in the dashboard with a
        // registration behind it: with it on and Stripe Tax inactive, every
        // checkout fails rather than merely charging no tax.
        if (StripeTax::isEnabled()) {
            Cashier::calculateTaxes();
        }

        // Per token owner. The limiter sits behind `auth:api`, so an
        // unauthenticated request never reaches it and needs no IP fallback.
        RateLimiter::for('mcp', fn (Request $request): Limit => Limit::perMinute(60)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        // Open client registration, per IP. An assistant such as Claude
        // registers from its own servers for each user who connects, so the
        // limit is wide; it stops a flood of client rows, not normal use.
        RateLimiter::for('mcp-registration', fn (Request $request): Limit => Limit::perMinute(30)
            ->by($request->ip() ?? 'unknown'));

        // The photos of one name search's rows load at once, eight at most.
        RateLimiter::for('name-search-photo', fn (Request $request): Limit => Limit::perMinute(60)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        // The browser extension, per signed-in user. Behind `auth:api` too.
        RateLimiter::for('extension', fn (Request $request): Limit => Limit::perMinute(60)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        // The DipCatch app, per signed-in user. Wider than the extension: one
        // screen makes several calls, and a phone catches up after a gap.
        RateLimiter::for('mobile', fn (Request $request): Limit => Limit::perMinute(120)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        // Each of these can call Google or Stripe, and wait for the lock on
        // the account's billing. The app sends in its purchases at a start.
        RateLimiter::for('mobile-billing', fn (Request $request): Limit => Limit::perMinute(10)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        Passport::useClientModel(OAuthClient::class);

        // The scopes of the browser extension and the app. Merged, never set:
        // `tokensCan` replaces the whole list, and laravel/mcp has put
        // `mcp:use` there.
        Passport::tokensCan(Registrar::ensureMcpScope() + [
            ExtensionScope::NAME => ExtensionScope::DESCRIPTION,
            MobileScope::NAME => MobileScope::DESCRIPTION,
        ]);

        // The screen a user sees when an assistant asks for access to their
        // DipCatch account.
        Passport::authorizationView(
            fn (array $parameters): Response => response()->view('mcp.authorize', $parameters),
        );

        // Cashier attaches its signature middleware only when a secret is
        // set, so a deployment that forgets STRIPE_WEBHOOK_SECRET accepts
        // forged billing events. routes/web.php registers the same endpoints
        // with verification always on, which fails closed instead.
        Cashier::ignoreRoutes();
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Every URL the app builds uses `APP_URL`, not the request host. On
        // Laravel Cloud the framework trusts all proxies, so a forged
        // `X-Forwarded-Host` would otherwise put another host into a password
        // reset mail, or into a sitemap the edge then caches for everyone.
        $appUrl = config()->string('app.url');
        URL::useOrigin($appUrl);
        URL::forceScheme(parse_url($appUrl, PHP_URL_SCHEME) ?: 'https');

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(static fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    protected function registerHealthChecks(): void
    {
        Health::checks([
            EnvironmentCheck::new(),
            DebugModeCheck::new(),
            CacheCheck::new(),
            DatabaseCheck::new(),
            // The heartbeat runs hourly (bootstrap/app.php), so one missed
            // run fails the check, and an hour's wait does not.
            ScheduleCheck::new()->heartbeatMaxAgeInMinutes(90),
            UsedDiskSpaceCheck::new(),
            CpuLoadCheck::new(),
            SecurityAdvisoriesCheck::new(),
            StripeWebhookSecretCheck::new(),
            SessionDriverCheck::new(),
            BillingConfigurationCheck::new(),
            LastSuccessfulScrapeCheck::new()
                ->warnAfterHours(48)
                ->failAfterHours(96),
            AdapterCanaryCheck::new(),
            CheckjebonFreshnessCheck::new()
                ->warnAfterHours(48)
                ->failAfterHours(96),
        ]);
    }
}

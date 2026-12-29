<?php declare(strict_types=1);

use App\Analytics\Http\ObjectionController;
use App\Enums\SocialProvider;
use App\Http\Controllers\AssetLinksController;
use App\Http\Controllers\AutoDetectTimezoneController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\GooglePlayNotificationController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LlmsTxtController;
use App\Http\Controllers\NameSearchPhotoController;
use App\Http\Controllers\OpenaiAppsChallengeController;
use App\Http\Controllers\ProductCardDetailsController;
use App\Http\Controllers\ProductMarkdownController;
use App\Http\Controllers\PublicProductController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\ShopPageController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SocialLoginController;
use App\Http\Controllers\UseCasePageController;
use App\Http\Middleware\MarketingLocale;
use App\Livewire\Billing\BillingPage;
use App\Livewire\Billing\ProPage;
use App\Livewire\Changelog\ChangelogPage;
use App\Livewire\Connections\ConnectionsPage;
use App\Livewire\Dashboard;
use App\Livewire\Products\AddProductWizard;
use App\Livewire\Products\EditProduct;
use App\Livewire\Products\ProductList;
use App\Livewire\Products\ProductShow;
use App\Livewire\ShoppingList\ShoppingListPage;
use App\Livewire\Stats\StatsPage;
use App\Livewire\Support\SupportPage;
use App\Support\MarketingUrl;
use App\Support\ShopPages;
use App\Support\UseCases;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Laravel\Cashier\Http\Controllers\PaymentController as CashierPaymentController;
use Laravel\Cashier\Http\Controllers\WebhookController as CashierWebhookController;
use Laravel\Cashier\Http\Middleware\VerifyWebhookSignature;

// Cashier's own route registration is off (see AppServiceProvider): these
// carry the signature middleware unconditionally, so an unsigned or
// unverifiable webhook is refused rather than acted on.
Route::prefix(Config::string('cashier.path', 'stripe'))->name('cashier.')->group(function (): void {
    Route::post('webhook', [CashierWebhookController::class, 'handleWebhook'])
        ->middleware(VerifyWebhookSignature::class)
        // Stripe posts server to server and holds no session token; the
        // signature above is what authenticates it. Excluded here rather
        // than by path in bootstrap/app.php, which cannot read the
        // configured Cashier path — a custom CASHIER_PATH would then fail
        // every correctly signed webhook on CSRF.
        ->withoutMiddleware(PreventRequestForgery::class)
        ->name('webhook');

    Route::get('payment/{id}', [CashierPaymentController::class, 'show'])->name('payment');
});

// Google Pub/Sub, server to server. The controller checks the token Google
// signs each call with.
Route::post('webhooks/google-play', GooglePlayNotificationController::class)
    ->withoutMiddleware([
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
    ])
    ->name('webhooks.google-play');

Route::view('/', 'welcome')->middleware(MarketingLocale::class)->name('home');
Route::view('privacy', 'privacy')->middleware(MarketingLocale::class)->name('privacy');
Route::post('analytics/objection', [ObjectionController::class, 'store'])->name('analytics.objection.store');
Route::delete('analytics/objection', [ObjectionController::class, 'destroy'])->name('analytics.objection.destroy');
Route::view('support', 'support')->middleware(MarketingLocale::class)->name('support');
Route::view('terms-of-service', 'terms')->middleware(MarketingLocale::class)->name('terms');

// `/privacy-policy` is the address given to Stripe and to anyone who guessed
// the conventional path. One canonical page, so it redirects rather than
// rendering a second copy, in the language an old `?lang=` link asks for.
Route::get('privacy-policy', fn (Request $request): RedirectResponse => redirect()->to(MarketingUrl::withoutLangQuery($request, 'privacy'), 301))
    ->name('privacy-policy');

// The browser extension's store page, so every link to it names one route.
Route::redirect('extension/chrome', 'https://chromewebstore.google.com/detail/dipcatch/bhejcelhggkljcaiemdcfonnjnegdnne')
    ->name('extension.chrome');

Route::view('pricing', 'pricing')->middleware(MarketingLocale::class)->name('pricing');

// One page per supported shop, plus the hub.
Route::get('shops', [ShopPageController::class, 'index'])
    ->middleware(MarketingLocale::class)
    ->name('shops');

Route::get('shops/{slug}', [ShopPageController::class, 'show'])
    ->where('slug', ShopPages::slugPattern())
    ->middleware(MarketingLocale::class)
    ->name('shop');

// The Poiesz page moved when the marketed host was corrected from `poiesz.nl`
// — a domain the chain does not use — to the one its webshop and its adapter
// actually answer on. The old address was in the sitemap, so it redirects
// rather than 404s.
Route::get('shops/poiesz-nl', fn (Request $request): RedirectResponse => redirect()->to(
    MarketingUrl::withoutLangQuery($request, 'shop', ['slug' => 'poiesz-supermarkten-nl']),
    301,
))->name('shop.poiesz-legacy');

// Etos and Walmart had pages until they started blocking DipCatch. Those
// addresses were in the sitemap, so they point at the shops page, which now
// lists both under the shops that block us.
foreach (['etos-nl', 'walmart-com'] as $blockedSlug) {
    Route::get("shops/{$blockedSlug}", fn (Request $request): RedirectResponse => redirect()->to(MarketingUrl::withoutLangQuery($request, 'shops'), 301))
        ->name("shop.blocked-legacy.{$blockedSlug}");
}

// One landing page per repeat-purchase category. The slug is constrained to
// the configured set so an unknown one 404s in the router, and the page never
// renders empty.
Route::get('price-alerts/{slug}', UseCasePageController::class)
    ->where('slug', UseCases::slugPattern())
    ->middleware(MarketingLocale::class)
    ->name('use-case');

// Our comparison of price alert apps, other people's included.
Route::view('price-alert-apps', 'price-alert-apps')->middleware(MarketingLocale::class)->name('price-alert-apps');

// The same pages in Dutch, each under the name of its English route behind
// `nl.`. MarketingUrl relies on that to find one from the other, so a new
// marketing page needs a route here too.
Route::prefix('nl')->name('nl.')->middleware(MarketingLocale::class . ':nl')->group(function (): void {
    Route::view('/', 'welcome')->name('home');
    Route::view('prijzen', 'pricing')->name('pricing');
    Route::view('privacy', 'privacy')->name('privacy');
    Route::view('voorwaarden', 'terms')->name('terms');
    Route::view('support', 'support')->name('support');
    Route::view('prijsalert-apps', 'price-alert-apps')->name('price-alert-apps');
    Route::get('winkels', [ShopPageController::class, 'index'])->name('shops');
    Route::get('winkels/{slug}', [ShopPageController::class, 'show'])->where('slug', ShopPages::slugPattern())->name('shop');
    Route::get('prijsalert/{slug}', UseCasePageController::class)->where('slug', UseCases::slugPattern('nl'))->name('use-case');
});

// Crawler-facing endpoints. Both drop the session middleware so the response
// carries no Set-Cookie: Cloudflare will not cache a response that sets one,
// and these are the two URLs where caching actually helps. The HSTS header
// appended in bootstrap/app.php stays on — it sets no cookie.
Route::get('sitemap.xml', SitemapController::class)
    ->withoutMiddleware([
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
    ])
    ->name('sitemap');

Route::get('llms.txt', LlmsTxtController::class)
    ->withoutMiddleware([
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
    ])
    ->name('llms');

Route::get('.well-known/openai-apps-challenge', OpenaiAppsChallengeController::class)
    ->withoutMiddleware([
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
    ])
    ->name('openai-apps-challenge');

Route::get('.well-known/assetlinks.json', AssetLinksController::class)
    ->withoutMiddleware([
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
    ])
    ->name('asset-links');

// Advertised in the scraper's own user agent, so shop operators who look it
// up land on a page that explains the crawler. English only, no locale
// middleware: the readers are operators, not customers.
Route::view('bot', 'bot')->name('bot');

// Public product share page — no auth, throttled per IP, exact 32-char
// alphanumeric slug. Lives outside the auth+verified group so guests
// can hit it.
Route::get('p/{slug}', PublicProductController::class)
    ->where('slug', '[A-Za-z0-9]{32}')
    ->middleware(ThrottleRequestsWithRedis::using('public-product'))
    ->name('product.public');

Route::get('p/{slug}.md', [PublicProductController::class, 'markdown'])
    ->where('slug', '[A-Za-z0-9]{32}')
    ->middleware(ThrottleRequestsWithRedis::using('public-product'))
    ->name('product.public.markdown');

// Public on purpose: the marketing pages point Pro here, and the controller
// decides between registration, checkout and the billing page. Guarding it
// with `auth` would only redirect a stranger to login and lose the intent.
// The interval is still accepted so older yearly links keep working.
Route::get('upgrade/{interval?}', [BillingController::class, 'upgrade'])
    ->whereIn('interval', ['monthly', 'yearly'])
    ->name('upgrade');

Route::middleware(['auth', EnsureEmailIsVerified::class])->group(function (): void {

    Route::post('push/subscribe', [PushSubscriptionController::class, 'store'])->name('push.subscribe');
    Route::delete('push/subscribe', [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');

    Route::post('billing/checkout/{interval?}', [BillingController::class, 'checkout'])
        ->whereIn('interval', ['monthly', 'yearly'])
        ->name('billing.checkout');
    Route::get('billing/portal', [BillingController::class, 'portal'])->name('billing.portal');

    Route::post('profile/timezone/auto-detect', AutoDetectTimezoneController::class)
        ->middleware(ThrottleRequestsWithRedis::using('auto-detect-timezone'))
        ->name('profile.timezone.auto-detect');
});

/*
| Social login. `guest` keeps a signed-in user out of a flow that would only
| swap their session, and the provider list is closed at the route so an
| unknown driver is a 404 rather than a container error.
*/
Route::middleware(['guest', ThrottleRequestsWithRedis::using('social-login')])->group(function (): void {
    Route::get('auth/{provider}/redirect', [SocialLoginController::class, 'redirect'])
        ->whereIn('provider', SocialProvider::values())
        ->name('social.redirect');

    Route::get('auth/{provider}/callback', [SocialLoginController::class, 'callback'])
        ->whereIn('provider', SocialProvider::values())
        ->name('social.callback');

    // Apple posts the callback cross-site (`response_mode=form_post`), so the
    // body carries no CSRF token and never can. Only Apple is allowed on this
    // route, and the provider's encrypted nonce cookie plus the signed
    // identity token are what authenticate the callback instead.
    Route::post('auth/{provider}/callback', [SocialLoginController::class, 'callback'])
        ->whereIn('provider', [SocialProvider::Apple->value])
        ->withoutMiddleware(PreventRequestForgery::class)
        ->name('social.callback.post');
});

Route::middleware(ThrottleRequestsWithRedis::using('invitation'))->group(function (): void {
    Route::get('invite/{token}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('invite/{token}', [InvitationController::class, 'redeem'])->name('invitation.redeem');
});

/*
|--------------------------------------------------------------------------
| Flux user-facing app  (specs/flux-user-app-migration.md)
|--------------------------------------------------------------------------
|
| The user-facing app. Every route is registered here in one place, and the
| middleware matches the Filament panel's authMiddleware exactly, so the access
| rules did not change when this replaced it.
|
*/
Route::prefix('app')
    ->name('app.')
    ->middleware(['auth', EnsureEmailIsVerified::class])
    ->group(function (): void {
        Route::livewire('/', Dashboard::class)->name('dashboard');
        Route::livewire('products', ProductList::class)->name('products.index');
        Route::livewire('products/create', AddProductWizard::class)->name('products.create');
        // Old links to the page for a product filled in by hand: now step 1's manual mode.
        Route::get('products/create-manual', fn (Request $request): RedirectResponse => redirect()->route('app.products.create', array_filter([
            'mode' => 'manual',
            'idea' => is_string($request->query('idea')) ? $request->query('idea') : '',
        ])))->name('products.create-manual');
        // Product ids are UUIDs. Without the constraint `products/{product}`
        // also matches `<uuid>.md`, and the markdown route below is never reached.
        Route::livewire('products/{product}', ProductShow::class)->whereUuid('product')->name('products.show');
        Route::get('products/{product}.md', ProductMarkdownController::class)->whereUuid('product')->name('products.markdown');
        // The hover panel of a product card, loaded when it opens.
        Route::get('products/{product}/card-details', ProductCardDetailsController::class)->whereUuid('product')->name('products.card-details');
        Route::livewire('products/{product}/edit', EditProduct::class)->whereUuid('product')->name('products.edit');
        Route::livewire('billing', BillingPage::class)->name('billing');
        Route::livewire('pro', ProPage::class)->name('pro');
        // Moved into settings; the old address keeps working for bookmarks.
        Route::permanentRedirect('notifications', '/settings/notifications')->name('notifications');
        Route::livewire('connections', ConnectionsPage::class)->name('connections');
        Route::livewire('support', SupportPage::class)->name('support');
        Route::livewire('changelog', ChangelogPage::class)->name('changelog');
        Route::livewire('stats', StatsPage::class)->name('stats');
        Route::livewire('shopping-list', ShoppingListPage::class)->name('shopping-list');
        Route::get('name-search/photo', NameSearchPhotoController::class)
            ->middleware([ValidateSignature::class, 'throttle:name-search-photo'])
            ->name('name-search.photo');
    });

require __DIR__ . '/settings.php';

<?php declare(strict_types=1);

use App\Enums\AiPromptPlace;
use App\Http\Controllers\App\AddShopController;
use App\Http\Controllers\App\AiFeatureController;
use App\Http\Controllers\App\AlertReadController;
use App\Http\Controllers\App\AlertSuggestionController;
use App\Http\Controllers\App\BillingPageController;
use App\Http\Controllers\App\CategorySuggestionController;
use App\Http\Controllers\App\ChangelogController;
use App\Http\Controllers\App\ConnectionController;
use App\Http\Controllers\App\CreateProductController;
use App\Http\Controllers\App\DashboardController;
use App\Http\Controllers\App\EditProductController;
use App\Http\Controllers\App\GtinWarningController;
use App\Http\Controllers\App\HiddenShopController;
use App\Http\Controllers\App\NameSearchController;
use App\Http\Controllers\App\ProductListController;
use App\Http\Controllers\App\ProductPageController;
use App\Http\Controllers\App\ProductPriceChangesController;
use App\Http\Controllers\App\ProductShareLinkController;
use App\Http\Controllers\App\ProductShopController;
use App\Http\Controllers\App\ProductTrackingController;
use App\Http\Controllers\App\ProPageController;
use App\Http\Controllers\App\SearchController;
use App\Http\Controllers\App\ShopLinkController;
use App\Http\Controllers\App\ShopNotesController;
use App\Http\Controllers\App\ShopPackSizeController;
use App\Http\Controllers\App\ShoppingListController;
use App\Http\Controllers\App\ShoppingListItemController;
use App\Http\Controllers\App\ShopProbeController;
use App\Http\Controllers\App\ShopReviewController;
use App\Http\Controllers\App\ShopSuggestionController;
use App\Http\Controllers\App\StatsController;
use App\Http\Controllers\App\SupportController;
use App\Http\Controllers\App\TrackingIdeaController;
use App\Http\Controllers\App\UncategorisedProductController;
use App\Http\Controllers\NameSearchPhotoController;
use App\Http\Controllers\ProductCardDetailsController;
use App\Http\Controllers\ProductMarkdownController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ShareAppShell;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Support\Facades\Route;

/*
 * The signed-in web app. React renders the pages, from `resources/js/pages`.
 * `resources/js/lib/routes.ts` names these routes for the browser;
 * `tests/Feature/Web/ClientRoutesTest.php` checks that the two agree.
 */

// The layout's own actions: search, alerts, crossing off the shopping list and
// the AI offer. Open to an account that has not verified its address, which sees the
// layout around its profile page.
Route::prefix('app')
    ->name('app.')
    ->middleware(['auth', HandleInertiaRequests::class, ShareAppShell::class])
    ->group(function (): void {
        Route::get('search', SearchController::class)->name('search');
        Route::post('search/empty', [SearchController::class, 'logEmpty'])->name('search.empty');
        Route::post('alerts/read', [AlertReadController::class, 'all'])->name('alerts.read-all');
        Route::post('alerts/{notification}/read', [AlertReadController::class, 'store'])->whereUuid('notification')->name('alerts.read');
        Route::patch('shopping-list/{product}', [ShoppingListItemController::class, 'update'])->whereUuid('product')->name('shopping-list.items.update');
        Route::delete('shopping-list/{product}', [ShoppingListItemController::class, 'destroy'])->whereUuid('product')->name('shopping-list.items.destroy');
        Route::post('ai-offer/shown', [AiFeatureController::class, 'offerShown'])->name('ai-offer.shown');
        Route::post('ai-offer', [AiFeatureController::class, 'acceptOffer'])->name('ai-offer.accept');
    });

Route::prefix('app')
    ->name('app.')
    ->middleware(['auth', EnsureEmailIsVerified::class, HandleInertiaRequests::class, ShareAppShell::class])
    ->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::patch('tracking-ideas', [TrackingIdeaController::class, 'hide'])->name('tracking-ideas.hide');
        Route::put('tracking-ideas/{idea}', [TrackingIdeaController::class, 'update'])->name('tracking-ideas.update');
        Route::delete('tracking-ideas/{idea}', [TrackingIdeaController::class, 'destroy'])->name('tracking-ideas.destroy');
        Route::put('products/{product}/category', [UncategorisedProductController::class, 'update'])->whereUuid('product')->name('products.category.update');
        Route::delete('products/{product}/category', [UncategorisedProductController::class, 'destroy'])->whereUuid('product')->name('products.category.destroy');
        Route::post('products/{product}/category/accept', [UncategorisedProductController::class, 'acceptSuggestion'])->whereUuid('product')->name('products.category.accept');
        Route::get('products', ProductListController::class)->name('products.index');
        // Tracking a product, in three steps.
        Route::get('products/create', [CreateProductController::class, 'create'])->name('products.create');
        Route::post('products', [CreateProductController::class, 'store'])->name('products.store');
        Route::post('products/manual', [CreateProductController::class, 'storeManual'])->name('products.store-manual');
        Route::patch('products/{product}/details', [CreateProductController::class, 'updateDetails'])->whereUuid('product')->name('products.details.update');
        Route::post('products/{product}/discovery', [CreateProductController::class, 'startDiscovery'])->whereUuid('product')->name('products.discovery.store');
        Route::put('products/{product}/alert', [CreateProductController::class, 'finish'])->whereUuid('product')->name('products.alert.update');
        Route::post('products/{product}/alert-suggestion', AlertSuggestionController::class)->whereUuid('product')->name('products.alert-suggestion');
        Route::post('name-search', [NameSearchController::class, 'store'])->name('name-search');
        Route::post('name-search/web', [NameSearchController::class, 'web'])->name('name-search.web');
        // Old links to the page for a product filled in by hand: now step 1's manual mode.
        Route::get('products/create-manual', fn (Request $request): RedirectResponse => redirect()->route('app.products.create', array_filter([
            'mode' => 'manual',
            'idea' => is_string($request->query('idea')) ? $request->query('idea') : '',
        ])))->name('products.create-manual');
        // Product ids are UUIDs. Without the constraint `products/{product}`
        // also matches `<uuid>.md`, and the markdown route below is never reached.
        Route::get('products/{product}', ProductPageController::class)->whereUuid('product')->name('products.show');
        Route::get('products/{product}.md', ProductMarkdownController::class)->whereUuid('product')->name('products.markdown');
        // The hover panel of a product card, loaded when it opens.
        Route::get('products/{product}/card-details', ProductCardDetailsController::class)->whereUuid('product')->name('products.card-details');
        // The product page's own actions.
        Route::get('products/{product}/price-changes', ProductPriceChangesController::class)->whereUuid('product')->name('products.price-changes');
        Route::patch('products/{product}/tracking', ProductTrackingController::class)->whereUuid('product')->name('products.tracking');
        Route::post('products/{product}/share-link', [ProductShareLinkController::class, 'store'])->whereUuid('product')->name('products.share-link.store');
        Route::put('products/{product}/share-link', [ProductShareLinkController::class, 'update'])->whereUuid('product')->name('products.share-link.update');
        Route::delete('products/{product}/share-link', [ProductShareLinkController::class, 'destroy'])->whereUuid('product')->name('products.share-link.destroy');
        Route::delete('products/{product}/gtin-warning', GtinWarningController::class)->whereUuid('product')->name('products.gtin-warning.destroy');
        Route::patch('products/{product}/shops/{shop}/url', ShopLinkController::class)->whereUuid(['product', 'shop'])->name('products.shops.url');
        Route::patch('products/{product}/shops/{shop}/pack-size', ShopPackSizeController::class)->whereUuid(['product', 'shop'])->name('products.shops.pack-size');
        Route::patch('products/{product}/shops/{shop}/notes', ShopNotesController::class)->whereUuid(['product', 'shop'])->name('products.shops.notes');
        Route::delete('products/{product}/shops/{shop}', [ProductShopController::class, 'destroy'])->whereUuid(['product', 'shop'])->name('products.shops.destroy');
        Route::post('products/{product}/category-suggestion', [CategorySuggestionController::class, 'store'])->whereUuid('product')->name('products.category-suggestion.store');
        Route::post('products/{product}/category-suggestion/accept', [CategorySuggestionController::class, 'accept'])->whereUuid('product')->name('products.category-suggestion.accept');
        Route::post('products/{product}/category-suggestion/decline', [CategorySuggestionController::class, 'decline'])->whereUuid('product')->name('products.category-suggestion.decline');
        // Adding a shop: reading its page, the suggested shops and their review.
        Route::post('shop-probe', ShopProbeController::class)->name('shop-probe');
        Route::post('products/{product}/shops', [AddShopController::class, 'store'])->whereUuid('product')->name('products.shops.store');
        Route::post('products/{product}/shops/link', [AddShopController::class, 'keepLink'])->whereUuid('product')->name('products.shops.keep-link');
        Route::post('products/{product}/suggestions/link', [AddShopController::class, 'keepSuggestion'])->whereUuid('product')->name('products.suggestions.keep-link');
        Route::post('products/{product}/suggestions/dismiss', [ShopSuggestionController::class, 'dismiss'])->whereUuid('product')->name('products.suggestions.dismiss');
        Route::post('products/{product}/findings/{finding}/dismiss', [ShopSuggestionController::class, 'dismissFinding'])->whereUuid('product')->whereNumber('finding')->name('products.findings.dismiss');
        Route::get('shop-review', [ShopReviewController::class, 'index'])->name('shop-review');
        Route::get('shop-review/{product}', [ShopReviewController::class, 'show'])->whereUuid('product')->name('shop-review.product');
        Route::post('hidden-shops', [HiddenShopController::class, 'store'])->name('hidden-shops.store');
        Route::delete('hidden-shops', [HiddenShopController::class, 'destroy'])->name('hidden-shops.destroy');

        Route::get('products/{product}/edit', [EditProductController::class, 'edit'])->whereUuid('product')->name('products.edit');
        Route::put('products/{product}', [EditProductController::class, 'update'])->whereUuid('product')->name('products.update');
        Route::delete('products/{product}', [EditProductController::class, 'destroy'])->whereUuid('product')->name('products.destroy');
        Route::get('billing', BillingPageController::class)->name('billing');
        Route::get('pro', ProPageController::class)->name('pro');
        // Moved into settings; the old address keeps working for bookmarks.
        Route::permanentRedirect('notifications', '/settings/notifications')->name('notifications');
        Route::get('connections', [ConnectionController::class, 'index'])->name('connections');
        Route::delete('connections/{token}', [ConnectionController::class, 'destroy'])->name('connections.destroy');
        Route::get('support', [SupportController::class, 'show'])->name('support');
        Route::post('support', [SupportController::class, 'store'])->name('support.store');
        Route::get('changelog', ChangelogController::class)->name('changelog');
        Route::get('stats', StatsController::class)->name('stats');
        Route::get('shopping-list', [ShoppingListController::class, 'show'])->name('shopping-list');
        Route::post('shopping-list/{product}', [ShoppingListItemController::class, 'store'])->whereUuid('product')->name('shopping-list.items.store');
        Route::delete('shopping-list/crossed-off', [ShoppingListController::class, 'clearCrossedOff'])->name('shopping-list.clear-crossed-off');
        // The prompts to switch an AI feature on, where that feature shows.
        Route::post('ai-prompts/{place}/switch-on', [AiFeatureController::class, 'switchOn'])->whereIn('place', AiPromptPlace::cases())->name('ai-prompts.switch-on');
        Route::post('ai-prompts/{place}/dismiss', [AiFeatureController::class, 'dismiss'])->whereIn('place', AiPromptPlace::cases())->name('ai-prompts.dismiss');
        Route::get('name-search/photo', NameSearchPhotoController::class)
            ->middleware([ValidateSignature::class, 'throttle:name-search-photo'])
            ->name('name-search.photo');
    });

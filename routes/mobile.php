<?php declare(strict_types=1);

use App\Http\Controllers\Extension\AccountController as ExtensionAccountController;
use App\Http\Controllers\Extension\PageController;
use App\Http\Controllers\Extension\ProductController as ExtensionProductController;
use App\Http\Controllers\Extension\ShopController;
use App\Http\Controllers\Mobile\AccountController;
use App\Http\Controllers\Mobile\AccountTrialController;
use App\Http\Controllers\Mobile\AlertController;
use App\Http\Controllers\Mobile\DeviceController;
use App\Http\Controllers\Mobile\NotificationController;
use App\Http\Controllers\Mobile\PlayPurchaseController;
use App\Http\Controllers\Mobile\ProductController;
use App\Http\Controllers\Mobile\SearchController;
use App\Http\Controllers\Mobile\ShoppingListController;
use App\Http\Middleware\RequireAppToken;
use App\Http\Middleware\RequireSupportedApp;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Support\Facades\Route;

/*
| The DipCatch app's API. Registered from bootstrap/app.php, which puts
| MobileLocale around it so that refusals are in the phone's language too.
|
| Installed versions keep calling these routes: add fields and routes, never
| change or remove one. Refusals use the extension API's JSON shape.
*/

Route::prefix('api/mobile/v1')
    ->name('mobile.')
    ->middleware(['auth:api', RequireAppToken::class, EnsureEmailIsVerified::class, 'scopes:mobile:use', 'throttle:mobile', RequireSupportedApp::class])
    ->group(function (): void {
        Route::get('me', [AccountController::class, 'show'])->name('me');
        Route::patch('me', [AccountController::class, 'update'])->name('me.update');
        Route::delete('token', [ExtensionAccountController::class, 'destroyToken'])->name('token.destroy');
        Route::delete('account', [AccountController::class, 'destroy'])->name('account.destroy');

        Route::get('products', [ProductController::class, 'index'])->name('products.index');
        Route::post('products', [ExtensionProductController::class, 'store'])->name('products.store');
        Route::post('pages/preview', [PageController::class, 'preview'])->name('pages.preview');
        Route::get('search', SearchController::class)->name('search');

        Route::get('shopping-list', [ShoppingListController::class, 'show'])->name('shopping-list.show');
        Route::post('shopping-list/changes', [ShoppingListController::class, 'change'])->name('shopping-list.change');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read', [NotificationController::class, 'read'])->name('notifications.read');

        Route::middleware('throttle:mobile-billing')->group(function (): void {
            Route::post('billing/trial', AccountTrialController::class)->name('billing.trial');
            Route::post('billing/play/purchases', PlayPurchaseController::class)->name('billing.play.purchases');
        });

        Route::put('devices/{installation}', [DeviceController::class, 'update'])->whereUuid('installation')->name('devices.update');
        Route::delete('devices/{installation}', [DeviceController::class, 'destroy'])->whereUuid('installation')->name('devices.destroy');

        Route::prefix('products/{product}')->whereUuid(['product', 'shop'])->group(function (): void {
            Route::get('/', [ProductController::class, 'show'])->name('products.show');
            Route::patch('/', [ProductController::class, 'update'])->name('products.update');
            Route::delete('/', [ProductController::class, 'destroy'])->name('products.destroy');
            Route::get('history', [ProductController::class, 'history'])->name('products.history');

            Route::put('alert', [AlertController::class, 'update'])->name('products.alert.update');
            Route::delete('alert', [AlertController::class, 'destroy'])->name('products.alert.destroy');

            Route::post('shops/preview', [ShopController::class, 'preview'])->name('products.shops.preview');
            Route::post('shops', [ShopController::class, 'store'])->name('products.shops.store');
            Route::delete('shops/{shop}', [ProductController::class, 'destroyShop'])->name('products.shops.destroy');
        });
    });

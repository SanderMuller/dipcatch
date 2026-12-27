<?php declare(strict_types=1);

use App\Http\Controllers\Extension\AccountController;
use App\Http\Controllers\Extension\KnownShopController;
use App\Http\Controllers\Extension\PageController;
use App\Http\Controllers\Extension\ProductController;
use App\Http\Controllers\Extension\ShopController;
use App\Http\Middleware\RequireAppToken;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Support\Facades\Route;

/*
| The browser extension's API. Registered from bootstrap/app.php.
|
| `scopes:extension:use` keeps an MCP token out, as `scopes:mcp:use` keeps
| an extension token out of /mcp. Refusals leave in one JSON shape,
| rendered in bootstrap/app.php for paths under api/extension/.
*/

Route::prefix('api/extension/v1')
    ->name('extension.')
    ->middleware(['auth:api', RequireAppToken::class, EnsureEmailIsVerified::class, 'scopes:extension:use', 'throttle:extension'])
    ->group(function (): void {
        Route::get('me', [AccountController::class, 'show'])->name('me');
        Route::delete('token', [AccountController::class, 'destroyToken'])->name('token.destroy');

        Route::get('tracked', [PageController::class, 'tracked'])->name('tracked');
        Route::get('shops', KnownShopController::class)->name('shops');
        Route::post('pages/preview', [PageController::class, 'preview'])->name('pages.preview');

        Route::post('products', [ProductController::class, 'store'])->name('products.store');

        Route::post('products/{product}/shops/preview', [ShopController::class, 'preview'])->whereUuid('product')->name('shops.preview');
        Route::post('products/{product}/shops', [ShopController::class, 'store'])->whereUuid('product')->name('shops.store');
    });

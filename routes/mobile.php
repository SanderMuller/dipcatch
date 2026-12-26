<?php declare(strict_types=1);

use App\Http\Controllers\Extension\AccountController as ExtensionAccountController;
use App\Http\Controllers\Mobile\AccountController;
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
    ->middleware(['auth:api', EnsureEmailIsVerified::class, 'scopes:mobile:use', 'throttle:mobile', RequireSupportedApp::class])
    ->group(function (): void {
        Route::get('me', [AccountController::class, 'show'])->name('me');
        Route::patch('me', [AccountController::class, 'update'])->name('me.update');
        Route::delete('token', [ExtensionAccountController::class, 'destroyToken'])->name('token.destroy');
    });

<?php declare(strict_types=1);

use App\Http\Controllers\Settings\AppearanceController;
use App\Http\Controllers\Settings\EmailVerificationController;
use App\Http\Controllers\Settings\NotificationPreferenceController;
use App\Http\Controllers\Settings\ProductFeatureController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\RegionalPreferenceController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\UsageTrackingController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ShareAppShell;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::middleware(['auth', HandleInertiaRequests::class, ShareAppShell::class])->group(function (): void {
    Route::redirect('settings', 'settings/profile');

    // Open to an account that has not verified its address: it may need to correct it.
    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('settings/profile/verification', EmailVerificationController::class)->name('profile.verification');
    Route::patch('settings/profile/regional', RegionalPreferenceController::class)->name('profile.regional');
    Route::patch('settings/profile/usage-tracking', UsageTrackingController::class)->name('profile.usage-tracking');
});

Route::middleware(['auth', EnsureEmailIsVerified::class, HandleInertiaRequests::class, ShareAppShell::class])->group(function (): void {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/notifications', [NotificationPreferenceController::class, 'edit'])->name('notifications.edit');
    Route::patch('settings/notifications', [NotificationPreferenceController::class, 'update'])->name('notifications.update');
    Route::post('settings/notifications/test', [NotificationPreferenceController::class, 'test'])->name('notifications.test');

    Route::get('settings/product-features', [ProductFeatureController::class, 'edit'])->name('product-features.edit');
    Route::patch('settings/product-features', [ProductFeatureController::class, 'update'])->name('product-features.update');

    Route::get('settings/appearance', AppearanceController::class)->name('appearance.edit');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(
            when(
                (Features::canManageTwoFactorAuthentication()
                    && Features::optionEnabled(Features::twoFactorAuthentication(), 'confirmPassword'))
                || (Features::canManagePasskeys()
                    && Features::optionEnabled(Features::passkeys(), 'confirmPassword')),
                ['password.confirm'],
                [],
            ),
        )
        ->name('security.edit');
    // Both ask for the password in the form itself.
    Route::put('settings/security/password', [SecurityController::class, 'updatePassword'])->name('security.password');
    Route::post('settings/security/sign-out-everywhere', [SecurityController::class, 'signOutEverywhere'])->name('security.sign-out-everywhere');
});

if (Features::canManagePasskeys()) {
    Route::get('.well-known/passkey-endpoints', function (): JsonResponse {
        return response()->json([
            'enroll' => route('security.edit'),
            'manage' => route('security.edit'),
        ]);
    })->name('well-known.passkeys');
}

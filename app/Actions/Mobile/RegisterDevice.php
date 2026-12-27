<?php declare(strict_types=1);

namespace App\Actions\Mobile;

use App\Models\MobileDevice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Registers a phone for push alerts, or moves it to the account that is signed
 * in on it now: it must not keep getting the alerts of the account before.
 */
final readonly class RegisterDevice
{
    public const int DEVICES_PER_USER = 10;

    public function __invoke(User $user, string $installationId, #[SensitiveParameter] string $pushToken, string $platform, string $appVersion): void
    {
        DB::transaction(function () use ($user, $installationId, $pushToken, $platform, $appVersion): void {
            // An app that was removed and installed again has a new
            // installation id, and can get its old token back.
            MobileDevice::query()->where('push_token', $pushToken)->whereKeyNot($installationId)->delete();

            MobileDevice::query()->updateOrCreate(['id' => $installationId], [
                'user_id' => $user->id,
                'push_token' => $pushToken,
                'platform' => $platform,
                'app_version' => $appVersion,
                'last_seen_at' => now(),
            ]);

            $others = $user->mobileDevices()
                ->whereKeyNot($installationId)
                ->latest('last_seen_at')
                ->limit(self::DEVICES_PER_USER - 1)
                ->pluck('id');

            $user->mobileDevices()->whereKeyNot([$installationId, ...$others])->delete();
        });
    }
}

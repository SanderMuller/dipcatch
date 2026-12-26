<?php declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Models\User;
use App\Services\Google\FcmClient;
use NotificationChannels\WebPush\WebPushChannel;

/** The push channels that reach an account now. */
final class PushChannels
{
    /**
     * `notify_via_push` means browser push. A phone is its own switch: it is
     * registered only while alerts are on in the app.
     *
     * @return list<class-string>
     */
    public static function for(User $user): array
    {
        $channels = [];

        if ($user->notify_via_push && $user->pushSubscriptions()->exists()) {
            $channels[] = WebPushChannel::class;
        }

        if (FcmClient::configured() && $user->mobileDevices()->exists()) {
            $channels[] = FcmChannel::class;
        }

        return $channels;
    }
}

<?php declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Jobs\SendPushToDevice;
use App\Models\User;
use App\Notifications\PushesAlerts;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Push to the DipCatch app. It takes the text of the browser push, so an alert
 * is worded in one place.
 */
final readonly class FcmChannel
{
    /** The app makes this channel on the phone, with the name a person sees in Android's settings. */
    private const string ANDROID_CHANNEL = 'price-alerts';

    public function send(User $user, Notification&PushesAlerts $notification): void
    {
        $message = self::message($notification->toWebPush($user));

        foreach ($user->mobileDevices()->get(['id']) as $device) {
            dispatch(new SendPushToDevice($device->id, $user->id, $message));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function message(WebPushMessage $push): array
    {
        ['title' => $title, 'body' => $body, 'icon' => $icon, 'data' => $data] = $push->toArray() + ['title' => '', 'body' => '', 'icon' => null, 'data' => null];

        $url = is_array($data) && is_string($data['url'] ?? null) ? $data['url'] : null;
        $path = $url === null ? null : parse_url($url, PHP_URL_PATH);
        // The page of a product ends in its id.
        $productId = is_string($path) && Str::isUuid(basename($path)) ? basename($path) : null;

        return [
            'notification' => [
                'title' => $title,
                'body' => $body,
                // A relative icon is the website's own, not a picture of the product.
                ...(is_string($icon) && str_starts_with($icon, 'https://') ? ['image' => $icon] : []),
            ],
            'android' => ['notification' => [
                'channel_id' => self::ANDROID_CHANNEL,
                // A newer alert for a product replaces the one still on the phone.
                ...($productId === null ? [] : ['tag' => $productId]),
            ]],
            // Without a path, a tap opens the app's Alerts screen.
            ...(is_string($path) ? ['data' => ['path' => $path]] : []),
        ];
    }
}

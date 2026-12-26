<?php declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use NotificationChannels\WebPush\WebPushMessage;

/** A notification that goes to browsers and phones, with one text for both. */
interface PushesAlerts
{
    public function toWebPush(User $notifiable): WebPushMessage;
}

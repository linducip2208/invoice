<?php

namespace App\Observers;

use App\Jobs\SendWebPushNotification;
use App\Models\AppNotification;

/**
 * In-app notifications are the single source of truth; every new one is
 * mirrored to the user's installed PWA devices as a Web Push message.
 */
class AppNotificationObserver
{
    public function created(AppNotification $notification): void
    {
        if (! $notification->user_id) {
            return;
        }

        SendWebPushNotification::dispatch(
            $notification->user_id,
            (string) $notification->title,
            (string) $notification->message,
            $notification->action_url,
        );
    }
}

<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\WebPushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Mirrors an in-app AppNotification to the user's installed PWA devices.
 * Queued so a slow push service never blocks the HTTP request that created
 * the notification.
 */
class SendWebPushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(
        public int $userId,
        public string $title,
        public string $body,
        public ?string $url = null,
    ) {
    }

    public function handle(WebPushService $push): void
    {
        $user = User::find($this->userId);

        if (! $user) {
            return;
        }

        $push->sendToUser($user, $this->title, $this->body, $this->url);
    }
}

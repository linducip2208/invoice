<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Http\Client\ClientInterface;

/**
 * Sends OS-level notifications to a user's registered devices through the
 * Web Push protocol (RFC 8030) with VAPID (RFC 8292) and aes128gcm (RFC 8188).
 *
 * The payload shape matches the `push` handler in public/sw.js.
 */
class WebPushService
{
    private ?ClientInterface $client = null;

    public function __construct(private PwaVapid $vapid)
    {
    }

    /** Override the PSR-18 client (tests, or a custom timeout/proxy setup). */
    public function useClient(?ClientInterface $client): static
    {
        $this->client = $client;

        return $this;
    }

    /**
     * @return int number of pushes accepted by the push services
     */
    public function sendToUser(User $user, string $title, string $body, ?string $url = null): int
    {
        // Check subscriptions first: it keeps the whole feature a no-op (and
        // avoids touching crypto/config) for users who never opted in.
        $subscriptions = $user->pushSubscriptions()->get();

        if ($subscriptions->isEmpty() || ! $this->vapid->configured()) {
            return 0;
        }

        $payload = json_encode([
            'title' => $title,
            'body' => mb_substr($body, 0, 300),
            'url' => $url ?: '/notifications',
            'icon' => '/icons/icon-192.png',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($payload === false) {
            return 0;
        }

        $webPush = new WebPush([
            'VAPID' => [
                'subject' => $this->vapid->subject(),
                'publicKey' => $this->vapid->publicKey(),
                'privateKey' => $this->vapid->privateKey(),
            ],
        ], ['TTL' => (int) config('pwa.ttl', 3600)], $this->client ?? $this->defaultClient());

        /** @var PushSubscription $subscription */
        foreach ($subscriptions as $subscription) {
            $webPush->queueNotification(Subscription::create([
                'endpoint' => $subscription->endpoint,
                'publicKey' => $subscription->keys_p256dh,
                'authToken' => $subscription->keys_auth,
                'contentEncoding' => $subscription->content_encoding ?: 'aes128gcm',
            ]), $payload);
        }

        $sent = 0;
        $expiredHashes = [];

        foreach ($webPush->flush() as $report) {
            if ($report->isSuccess()) {
                $sent++;

                continue;
            }

            // Only the hash is logged: an endpoint is a capability URL and
            // must not end up in log files.
            $hash = hash('sha256', $report->getEndpoint());

            if ($report->isSubscriptionExpired()) {
                $expiredHashes[] = $hash;
            }

            Log::warning('webpush.delivery_failed', [
                'endpoint_hash' => $hash,
                'reason' => $report->getReason(),
            ]);
        }

        if ($expiredHashes !== []) {
            $user->pushSubscriptions()->whereIn('endpoint_hash', $expiredHashes)->delete();
        }

        return $sent;
    }

    private function defaultClient(): ?ClientInterface
    {
        $timeout = max(1, (int) config('pwa.timeout', 15));

        // Guzzle implements PSR-18; set timeouts so a stalled push service
        // cannot pin a queue worker.
        if (class_exists(\GuzzleHttp\Client::class)) {
            return new \GuzzleHttp\Client([
                'timeout' => $timeout,
                'connect_timeout' => min(5, $timeout),
            ]);
        }

        return null; // library falls back to PSR-18 discovery
    }
}

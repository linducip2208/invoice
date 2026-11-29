<?php

namespace App\Jobs;

use App\Models\TenantWebhook;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Delivers one outbound tenant webhook with an HMAC-SHA256 signature so the
 * receiver can verify both authenticity and integrity of the raw body.
 *
 * Headers:
 *   X-Invocely-Event: invoice.paid
 *   X-Invocely-Signature: sha256=<hex hmac of the raw body>
 */
class SendTenantWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 30];

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public int $webhookId,
        public string $event,
        public array $payload,
    ) {
    }

    public function handle(): void
    {
        $hook = TenantWebhook::withoutGlobalScopes()->find($this->webhookId);

        if (! $hook || ! $hook->is_active || ! in_array($this->event, (array) $hook->events, true)) {
            return;
        }

        $body = json_encode([
            'event' => $this->event,
            'sent_at' => now()->toIso8601String(),
            'data' => $this->payload,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($body === false) {
            return;
        }

        $signature = hash_hmac('sha256', $body, (string) $hook->secret);

        $response = Http::timeout(10)
            ->withHeaders([
                'Content-Type' => 'application/json',
                'X-Invocely-Event' => $this->event,
                'X-Invocely-Signature' => 'sha256=' . $signature,
            ])
            ->withBody($body, 'application/json')
            ->send('POST', $hook->url);

        if ($response->failed()) {
            $hook->increment('failure_count');

            throw new RuntimeException(
                "Tenant webhook {$this->event} failed with HTTP {$response->status()} for hook {$hook->id}"
            );
        }

        $hook->forceFill([
            'last_fired_at' => now(),
            'failure_count' => 0,
        ])->saveQuietly();
    }
}

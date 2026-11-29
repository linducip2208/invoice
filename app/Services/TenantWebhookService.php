<?php

namespace App\Services;

use App\Jobs\SendTenantWebhook;
use App\Models\TenantWebhook;

/**
 * Fans an event out to every active outbound webhook of a workspace that
 * subscribed to it. Delivery itself happens in a queued job so a slow or dead
 * endpoint can never block the HTTP request that triggered the event.
 */
class TenantWebhookService
{
    /**
     * @param  array<string, mixed>  $payload
     * @return int number of hooks queued
     */
    public function dispatch(string $event, ?int $workspaceId, array $payload): int
    {
        if (! $workspaceId) {
            return 0;
        }

        $hooks = TenantWebhook::withoutGlobalScopes()
            ->where('workspace_id', $workspaceId)
            ->where('is_active', true)
            ->get()
            ->filter(fn (TenantWebhook $hook) => in_array($event, (array) $hook->events, true));

        foreach ($hooks as $hook) {
            SendTenantWebhook::dispatch($hook->id, $event, $payload);
        }

        return $hooks->count();
    }
}

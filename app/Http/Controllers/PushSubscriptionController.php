<?php

namespace App\Http\Controllers;

use App\Services\PwaVapid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushSubscriptionController extends Controller
{
    public function __construct(private PwaVapid $vapid)
    {
    }

    /**
     * Public VAPID key used by the browser to create a subscription.
     */
    public function key(): JsonResponse
    {
        $this->vapid->ensureKeys();

        return response()->json(['publicKey' => $this->vapid->publicKey()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:1000', 'url', 'starts_with:https://'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'contentEncoding' => ['nullable', 'string', 'in:aesgcm,aes128gcm'],
            'deviceLabel' => ['nullable', 'string', 'max:120'],
        ]);

        // First subscriber provisions the server key pair (one-time).
        $this->vapid->ensureKeys();

        $request->user()->pushSubscriptions()->updateOrCreate(
            ['endpoint_hash' => hash('sha256', $data['endpoint'])],
            [
                'endpoint' => $data['endpoint'],
                'workspace_id' => workspace()?->id,
                'keys_p256dh' => $data['keys']['p256dh'],
                'keys_auth' => $data['keys']['auth'],
                'content_encoding' => $data['contentEncoding'] ?? 'aes128gcm',
                'device_label' => empty($data['deviceLabel']) ? null : mb_substr($data['deviceLabel'], 0, 120),
                'ua' => mb_substr((string) $request->userAgent(), 0, 500),
                'last_used_at' => now(),
            ]
        );

        return response()->json([
            'ok' => true,
            'publicKey' => $this->vapid->publicKey(),
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:1000'],
        ]);

        $request->user()->pushSubscriptions()
            ->where('endpoint_hash', hash('sha256', $data['endpoint']))
            ->delete();

        return response()->json(['ok' => true]);
    }
}

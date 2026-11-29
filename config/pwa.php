<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Web Push (VAPID)
    |--------------------------------------------------------------------------
    |
    | Keys are normally generated once by `php artisan pwa:vapid` and stored
    | encrypted in app_settings (zero-config). Set both env values to manage
    | them outside the database instead; a half-configured pair is ignored.
    |
    */

    'vapid' => [
        // Empty env values must not win over the fallback (VAPID requires a
        // mailto: or https: subject, so '' would break the handshake).
        'subject' => env('VAPID_SUBJECT') ?: 'mailto:' . (env('MAIL_FROM_ADDRESS') ?: 'support@invocely.test'),
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
    ],

    // Seconds the push service may hold a message while the device is offline.
    'ttl' => (int) env('WEBPUSH_TTL', 3600),

    // Per-request timeout (seconds) so a slow push endpoint cannot pin a worker.
    'timeout' => (int) env('WEBPUSH_TIMEOUT', 15),

];

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A browser/device endpoint that agreed to receive Web Push messages.
 * Scoped per user (not per workspace): one device follows the person.
 */
class PushSubscription extends Model
{
    protected $fillable = [
        'user_id', 'workspace_id', 'endpoint', 'endpoint_hash',
        'keys_p256dh', 'keys_auth', 'content_encoding',
        'device_label', 'ua', 'last_used_at',
    ];

    // Never let these leak through JSON responses or logs.
    protected $hidden = ['endpoint', 'keys_p256dh', 'keys_auth'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $subscription) {
            $subscription->endpoint_hash = hash('sha256', (string) $subscription->endpoint);
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

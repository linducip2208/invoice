<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The push_subscriptions table already existed (dormant) with a 500-char
 * endpoint and no dedupe key. Web Push needs a stable per-device identity and
 * the content encoding declared by the browser.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('push_subscriptions', function (Blueprint $table) {
            $table->char('endpoint_hash', 64)->nullable()->after('endpoint');
            $table->string('content_encoding', 20)->default('aes128gcm')->after('keys_auth');
        });

        // Backfill any pre-existing rows so the unique index below can apply.
        DB::table('push_subscriptions')->select('id', 'endpoint')
            ->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('push_subscriptions')
                        ->where('id', $row->id)
                        ->update(['endpoint_hash' => hash('sha256', (string) $row->endpoint)]);
                }
            });

        Schema::table('push_subscriptions', function (Blueprint $table) {
            $table->unique(['user_id', 'endpoint_hash'], 'push_subscriptions_user_endpoint_unique');
        });
    }

    public function down(): void
    {
        Schema::table('push_subscriptions', function (Blueprint $table) {
            $table->dropUnique('push_subscriptions_user_endpoint_unique');
            $table->dropColumn(['endpoint_hash', 'content_encoding']);
        });
    }
};

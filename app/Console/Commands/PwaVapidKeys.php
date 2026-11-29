<?php

namespace App\Console\Commands;

use App\Services\PwaVapid;
use Illuminate\Console\Command;

class PwaVapidKeys extends Command
{
    protected $signature = 'pwa:vapid {--force : Replace the existing key pair (invalidates every subscription)}';

    protected $description = 'Generate VAPID keys for Web Push notifications';

    public function handle(PwaVapid $vapid): int
    {
        if ($vapid->usingEnv()) {
            $this->info('VAPID keys come from env (VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY). Nothing to generate.');
            $this->line('Public key: ' . $vapid->publicKey());

            return self::SUCCESS;
        }

        if ($vapid->configured() && ! $this->option('force')) {
            $this->info('VAPID keys already exist.');
            $this->line('Public key: ' . $vapid->publicKey());
            $this->line('Use --force to replace them (all push subscriptions will stop working).');

            return self::SUCCESS;
        }

        $keys = $vapid->generate();

        $this->info('VAPID key pair generated and stored encrypted in app_settings.');
        $this->line('Public key: ' . $keys['publicKey']);

        if ($this->option('force')) {
            $this->warn('Existing devices must re-enable notifications (old subscriptions are now invalid).');
        }

        return self::SUCCESS;
    }
}

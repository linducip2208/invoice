<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class InstallCommand extends Command
{
    protected $signature = 'app:install
                            {--demo : Seed demo workspace + superadmin accounts (never for production)}
                            {--optimize : Cache config/routes/views after install}
                            {--skip-seed : Only schema, no plans/templates}';

    protected $description = 'One-command installer: key, storage link, migrations, seeders, VAPID keys';

    public function handle(): int
    {
        $this->components->info('Invocely installer');

        if (! config('app.key')) {
            $this->components->task('Generating APP_KEY', fn () => $this->callSilent('key:generate', ['--force' => true]) === 0);
        } else {
            $this->components->task('APP_KEY already set', fn () => true);
        }

        $this->components->task('Linking public/storage', function () {
            $link = public_path('storage');

            // A broken junction/symlink (common when the project folder was
            // renamed or copied) makes symlink() fail with "already exists".
            if (is_link($link) && realpath($link) === false) {
                @unlink($link);
            }

            if (File::exists($link)) {
                return true;
            }

            return $this->callSilent('storage:link') === 0;
        });

        $this->components->task('Running migrations', fn () => $this->callSilent('migrate', ['--force' => true]) === 0);

        if (! $this->option('skip-seed')) {
            if ($this->option('demo')) {
                // DatabaseSeeder reads SEED_DEMO through Laravel's Env repository
                // ($_ENV/$_SERVER adapters), not putenv().
                $_ENV['SEED_DEMO'] = $_SERVER['SEED_DEMO'] = 'true';
                $this->components->warn('Demo accounts will be seeded. Remove them before going live.');
            }

            $this->components->task('Seeding plans, templates & demo data', fn () => $this->callSilent('db:seed', ['--force' => true]) === 0);
        }

        $this->components->task('Preparing Web Push keys', fn () => $this->callSilent('pwa:vapid') === 0);

        if ($this->option('optimize')) {
            $this->components->task('Caching config, routes and views', function () {
                $ok = $this->callSilent('config:cache') === 0;
                $ok = $this->callSilent('route:cache') === 0 && $ok;
                $ok = $this->callSilent('view:cache') === 0 && $ok;

                return $ok;
            });
        }

        $this->newLine();
        $this->components->info('Done. Next steps:');
        $this->line('  1. Set APP_URL, DB_*, MAIL_* and LICENSE_* in .env');
        $this->line('  2. Run a queue worker: php artisan queue:work');
        $this->line('  3. Add the scheduler cron: * * * * * cd /path && php artisan schedule:run');
        $this->line('  4. Production: APP_DEBUG=false, LICENSE_DEV_BYPASS=false, SEED_DEMO unset');

        return self::SUCCESS;
    }
}

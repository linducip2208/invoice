<?php

namespace App\Console\Commands;

use App\Jobs\SendScheduledReport;
use App\Models\ReportSubscription;
use Illuminate\Console\Command;

class SendScheduledReports extends Command
{
    protected $signature = 'reports:send-scheduled {--limit=100 : Maximum subscriptions per run}';

    protected $description = 'Email due scheduled reports (weekly/monthly/quarterly)';

    public function handle(): int
    {
        $due = ReportSubscription::withoutGlobalScopes()
            ->where('is_active', true)
            ->where(function ($query) {
                $query->whereNull('next_send_at')->orWhere('next_send_at', '<=', now());
            })
            ->orderBy('next_send_at')
            ->limit(max(1, (int) $this->option('limit')))
            ->pluck('id');

        foreach ($due as $id) {
            SendScheduledReport::dispatch($id);
        }

        $this->info("Queued {$due->count()} scheduled report(s).");

        return self::SUCCESS;
    }
}

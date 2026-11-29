<?php

namespace App\Jobs;

use App\Mail\ScheduledReportMail;
use App\Models\Invoice;
use App\Models\ReportSubscription;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * Builds a period summary for one report subscription, emails it with a CSV
 * attachment, then schedules the next run.
 */
class SendScheduledReport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public int $subscriptionId)
    {
    }

    public function handle(): void
    {
        $subscription = ReportSubscription::withoutGlobalScopes()
            ->with('user')
            ->find($this->subscriptionId);

        if (! $subscription || ! $subscription->is_active) {
            return;
        }

        $user = $subscription->user;

        if (! $user) {
            $subscription->forceFill(['is_active' => false])->saveQuietly();

            return;
        }

        $start = match ($subscription->frequency) {
            'monthly' => now()->subMonth(),
            'quarterly' => now()->subMonths(3),
            default => now()->subWeek(),
        };
        $end = now();

        $query = Invoice::withoutGlobalScopes()
            ->where('workspace_id', $subscription->workspace_id)
            ->whereBetween('issue_date', [$start->toDateString(), $end->toDateString()]);

        $invoices = (clone $query)
            ->with(['client' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'name')])
            ->orderBy('issue_date')
            ->limit(500)
            ->get();

        $summary = [
            'count' => (clone $query)->count(),
            'invoiced' => (float) (clone $query)->sum('total'),
            'paid' => (float) (clone $query)->sum('amount_paid'),
            'outstanding' => (float) (clone $query)->sum('balance_due'),
            'overdue' => (clone $query)->where('balance_due', '>', 0)->whereDate('due_date', '<', now())->count(),
            'currency' => $invoices->first()?->currency ?? 'IDR',
        ];

        $rows = $invoices->map(fn (Invoice $invoice) => [
            'invoice_no' => $invoice->invoice_no,
            'issue_date' => optional($invoice->issue_date)->toDateString(),
            'due_date' => optional($invoice->due_date)->toDateString(),
            'client' => $invoice->client?->name,
            'status' => $invoice->status,
            'total' => $invoice->total,
            'balance_due' => $invoice->balance_due,
            'currency' => $invoice->currency,
        ])->all();

        $periodLabel = $start->format('d M Y') . ' – ' . $end->format('d M Y');

        Mail::to($user->email)->send(new ScheduledReportMail(
            $subscription,
            $summary,
            $rows,
            $this->toCsv($rows),
            $periodLabel,
        ));

        $subscription->forceFill(['last_sent_at' => now()])->saveQuietly();
        $subscription->forceFill(['next_send_at' => $subscription->computeNextSend()])->saveQuietly();
    }

    /** @param list<array<string, mixed>> $rows */
    private function toCsv(array $rows): string
    {
        $stream = fopen('php://temp', 'r+');

        fputcsv($stream, ['invoice_no', 'issue_date', 'due_date', 'client', 'status', 'total', 'balance_due', 'currency']);
        foreach ($rows as $row) {
            fputcsv($stream, [
                $row['invoice_no'], $row['issue_date'], $row['due_date'], $row['client'],
                $row['status'], $row['total'], $row['balance_due'], $row['currency'],
            ]);
        }

        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }
}

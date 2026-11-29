<?php

namespace App\Mail;

use App\Models\ReportSubscription;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ScheduledReportMail extends Mailable
{
    public function __construct(
        public ReportSubscription $subscription,
        public array $summary,
        public array $rows,
        public string $csv,
        public string $periodLabel,
    ) {
    }

    public function envelope(): Envelope
    {
        $label = str_replace('_', ' ', ucfirst((string) $this->subscription->report_type));

        return new Envelope(subject: $label . ' — ' . $this->periodLabel);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.scheduled-report');
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->csv, 'laporan-' . $this->subscription->report_type . '.csv')
                ->withMime('text/csv'),
        ];
    }
}

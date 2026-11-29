<?php

namespace App\Observers;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\InvoicePublicView;
use App\Models\Payment;
use App\Services\TenantWebhookService;

/**
 * Maps model events to the outbound webhook event names exposed in the UI:
 * invoice.created, invoice.sent, invoice.paid, invoice.viewed,
 * payment.received, client.created.
 *
 * Registered on Invoice, Payment, Client and InvoicePublicView, so `created`
 * dispatches by model type.
 */
class TenantWebhookObserver
{
    public function __construct(private TenantWebhookService $webhooks)
    {
    }

    public function created(object $model): void
    {
        if ($model instanceof Invoice) {
            $this->invoiceEvent('invoice.created', $model);

            return;
        }

        if ($model instanceof Payment) {
            $this->webhooks->dispatch('payment.received', $model->workspace_id, [
                'id' => $model->id,
                'invoice_id' => $model->invoice_id,
                'amount' => $model->amount,
                'currency' => $model->currency,
                'method' => $model->payment_method,
                'channel' => $model->channel,
                'payment_date' => $model->payment_date,
            ]);

            return;
        }

        if ($model instanceof Client) {
            $this->webhooks->dispatch('client.created', $model->workspace_id, [
                'id' => $model->id,
                'name' => $model->name,
                'email' => $model->email,
            ]);

            return;
        }

        if ($model instanceof InvoicePublicView) {
            $invoice = $model->invoice;

            if ($invoice) {
                $this->webhooks->dispatch('invoice.viewed', $invoice->workspace_id, [
                    'invoice_id' => $invoice->id,
                    'invoice_no' => $invoice->invoice_no,
                ]);
            }
        }
    }

    public function updated(object $model): void
    {
        if (! $model instanceof Invoice || ! $model->wasChanged('status')) {
            return;
        }

        $event = match ($model->status) {
            'sent' => 'invoice.sent',
            'paid' => 'invoice.paid',
            default => null,
        };

        if ($event) {
            $this->invoiceEvent($event, $model);
        }
    }

    private function invoiceEvent(string $event, Invoice $invoice): void
    {
        $this->webhooks->dispatch($event, $invoice->workspace_id, [
            'id' => $invoice->id,
            'invoice_no' => $invoice->invoice_no,
            'status' => $invoice->status,
            'total' => $invoice->total,
            'currency' => $invoice->currency,
            'client_id' => $invoice->client_id,
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Jobs\SendTenantWebhook;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\InvoicePublicView;
use App\Models\Payment;
use App\Models\TenantWebhook;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TenantWebhookTest extends TestCase
{
    use RefreshDatabase;

    private function workspace(): Workspace
    {
        $user = User::factory()->create();
        $workspace = Workspace::factory()->create();
        $user->workspaces()->attach($workspace->id, ['role' => 'admin']);
        session(['current_workspace_id' => $workspace->id]);

        return $workspace;
    }

    private function hook(Workspace $workspace, array $events, bool $active = true): TenantWebhook
    {
        return TenantWebhook::create([
            'workspace_id' => $workspace->id,
            'url' => 'https://hooks.example.test/endpoint',
            'events' => $events,
            'is_active' => $active,
        ]);
    }

    private function invoice(Workspace $workspace): Invoice
    {
        $client = Client::factory()->create(['workspace_id' => $workspace->id]);

        return Invoice::factory()->create([
            'workspace_id' => $workspace->id,
            'client_id' => $client->id,
        ]);
    }

    #[Test]
    public function invoice_created_queues_the_subscribed_webhook(): void
    {
        Queue::fake();
        $workspace = $this->workspace();
        $hook = $this->hook($workspace, ['invoice.created']);

        $this->invoice($workspace);

        Queue::assertPushed(SendTenantWebhook::class, fn (SendTenantWebhook $job) => $job->webhookId === $hook->id
            && $job->event === 'invoice.created'
            && $job->payload['invoice_no'] !== null);
    }

    #[Test]
    public function unsubscribed_and_inactive_hooks_are_skipped(): void
    {
        Queue::fake();
        $workspace = $this->workspace();
        $unsubscribed = $this->hook($workspace, ['payment.received']);
        $inactive = $this->hook($workspace, ['invoice.created'], active: false);

        $this->invoice($workspace);

        Queue::assertNotPushed(SendTenantWebhook::class, fn (SendTenantWebhook $job) => in_array($job->webhookId, [$unsubscribed->id, $inactive->id], true));
    }

    #[Test]
    public function status_transitions_emit_sent_and_paid_events(): void
    {
        Queue::fake();
        $workspace = $this->workspace();
        $this->hook($workspace, ['invoice.sent', 'invoice.paid']);

        $invoice = $this->invoice($workspace);
        $invoice->update(['status' => 'sent']);
        $invoice->update(['status' => 'paid']);

        Queue::assertPushed(SendTenantWebhook::class, fn (SendTenantWebhook $job) => $job->event === 'invoice.sent');
        Queue::assertPushed(SendTenantWebhook::class, fn (SendTenantWebhook $job) => $job->event === 'invoice.paid');
    }

    #[Test]
    public function payment_and_client_and_public_view_emit_their_events(): void
    {
        Queue::fake();
        $workspace = $this->workspace();
        $this->hook($workspace, ['payment.received', 'client.created', 'invoice.viewed']);
        $invoice = $this->invoice($workspace);

        Payment::factory()->create([
            'workspace_id' => $workspace->id,
            'invoice_id' => $invoice->id,
        ]);

        Client::factory()->create(['workspace_id' => $workspace->id]);

        InvoicePublicView::create([
            'invoice_id' => $invoice->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'viewed_at' => now(),
        ]);

        Queue::assertPushed(SendTenantWebhook::class, fn (SendTenantWebhook $job) => $job->event === 'payment.received');
        Queue::assertPushed(SendTenantWebhook::class, fn (SendTenantWebhook $job) => $job->event === 'client.created');
        Queue::assertPushed(SendTenantWebhook::class, fn (SendTenantWebhook $job) => $job->event === 'invoice.viewed');
    }

    #[Test]
    public function delivery_signs_the_raw_body_and_updates_last_fired_at(): void
    {
        Http::fake(['*' => Http::response('', 200)]);
        $workspace = $this->workspace();
        $hook = $this->hook($workspace, ['invoice.paid']);

        (new SendTenantWebhook($hook->id, 'invoice.paid', ['id' => 42, 'total' => '150000.00']))->handle();

        Http::assertSent(function ($request) use ($hook) {
            $expected = 'sha256=' . hash_hmac('sha256', $request->body(), $hook->secret);

            return $request->url() === $hook->url
                && $request->method() === 'POST'
                && $request->hasHeader('X-Invocely-Event', 'invoice.paid')
                && $request->hasHeader('X-Invocely-Signature', $expected)
                && str_contains($request->body(), '"event":"invoice.paid"');
        });

        $hook->refresh();
        $this->assertNotNull($hook->last_fired_at);
        $this->assertSame(0, (int) $hook->failure_count);
    }

    #[Test]
    public function a_failed_delivery_increments_failure_count_and_raises(): void
    {
        Http::fake(['*' => Http::response(['error' => 'nope'], 500)]);
        $workspace = $this->workspace();
        $hook = $this->hook($workspace, ['invoice.paid']);

        try {
            (new SendTenantWebhook($hook->id, 'invoice.paid', ['id' => 1]))->handle();
            $this->fail('Expected RuntimeException for a failed delivery');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('HTTP 500', $e->getMessage());
        }

        $this->assertSame(1, (int) $hook->fresh()->failure_count);
    }
}

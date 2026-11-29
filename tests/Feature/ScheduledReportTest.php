<?php

namespace Tests\Feature;

use App\Jobs\SendScheduledReport;
use App\Mail\ScheduledReportMail;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\ReportSubscription;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ScheduledReportTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: Workspace} */
    private function workspace(): array
    {
        $user = User::factory()->create();
        $workspace = Workspace::factory()->create();
        $user->workspaces()->attach($workspace->id, ['role' => 'admin']);
        session(['current_workspace_id' => $workspace->id]);

        return [$user, $workspace];
    }

    private function subscription(User $user, Workspace $workspace, array $overrides = []): ReportSubscription
    {
        return ReportSubscription::create(array_merge([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'report_type' => 'weekly_summary',
            'frequency' => 'weekly',
            'day_of_week' => 1,
            'day_of_month' => 1,
            'hour' => 8,
            'is_active' => true,
            'next_send_at' => now()->subHour(),
        ], $overrides));
    }

    #[Test]
    public function the_command_queues_only_due_and_active_subscriptions(): void
    {
        Queue::fake();
        [$user, $workspace] = $this->workspace();

        $due = $this->subscription($user, $workspace, ['next_send_at' => now()->subHour()]);
        $future = $this->subscription($user, $workspace, ['next_send_at' => now()->addDay()]);
        $inactive = $this->subscription($user, $workspace, ['is_active' => false, 'next_send_at' => now()->subHour()]);

        $this->artisan('reports:send-scheduled')->assertSuccessful();

        Queue::assertPushed(SendScheduledReport::class, fn (SendScheduledReport $job) => $job->subscriptionId === $due->id);
        Queue::assertNotPushed(SendScheduledReport::class, fn (SendScheduledReport $job) => $job->subscriptionId === $future->id);
        Queue::assertNotPushed(SendScheduledReport::class, fn (SendScheduledReport $job) => $job->subscriptionId === $inactive->id);
    }

    #[Test]
    public function the_job_emails_the_report_and_reschedules(): void
    {
        Mail::fake();
        [$user, $workspace] = $this->workspace();
        $subscription = $this->subscription($user, $workspace);

        $client = Client::factory()->create(['workspace_id' => $workspace->id]);
        Invoice::factory()->create([
            'workspace_id' => $workspace->id,
            'client_id' => $client->id,
            'status' => 'sent',
            'total' => 100000,
            'amount_paid' => 40000,
            'balance_due' => 60000,
            'issue_date' => now()->subDays(2),
            'due_date' => now()->subDay(),
            'currency' => 'IDR',
        ]);

        (new SendScheduledReport($subscription->id))->handle();

        Mail::assertSent(ScheduledReportMail::class, function (ScheduledReportMail $mail) use ($user) {
            return $mail->hasTo($user->email)
                && $mail->summary['count'] === 1
                && (float) $mail->summary['outstanding'] === 60000.0
                && $mail->summary['overdue'] === 1
                && str_contains($mail->csv, 'invoice_no');
        });

        $subscription->refresh();
        $this->assertNotNull($subscription->last_sent_at);
        $this->assertNotNull($subscription->next_send_at);
        $this->assertTrue($subscription->next_send_at->isFuture());
    }

    #[Test]
    public function inactive_subscriptions_are_not_emailed(): void
    {
        Mail::fake();
        [$user, $workspace] = $this->workspace();
        $subscription = $this->subscription($user, $workspace, ['is_active' => false]);

        (new SendScheduledReport($subscription->id))->handle();

        Mail::assertNothingSent();
    }

    #[Test]
    public function a_deleted_subscription_is_a_noop(): void
    {
        Mail::fake();

        (new SendScheduledReport(999999))->handle();

        Mail::assertNothingSent();
    }
}

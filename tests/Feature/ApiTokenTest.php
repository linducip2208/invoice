<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceApiToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ApiTokenTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Workspace $workspace;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPlans();

        $this->user = User::factory()->create();
        $this->workspace = Workspace::factory()->create();
        $this->user->workspaces()->attach($this->workspace->id, ['role' => 'admin']);
        $this->giveBusinessPlan($this->workspace);

        $this->token = WorkspaceApiToken::generate($this->workspace->id, $this->user->id, 'pHpunit')['token'];
    }

    private function auth(): array
    {
        return ['Authorization' => 'Bearer ' . $this->token, 'Accept' => 'application/json'];
    }

    private function invoice(Workspace $workspace, string $no = 'INV-API-1'): Invoice
    {
        $client = Client::factory()->create(['workspace_id' => $workspace->id]);

        return Invoice::factory()->create([
            'workspace_id' => $workspace->id,
            'client_id' => $client->id,
            'invoice_no' => $no,
            'status' => 'sent',
            'total' => 125000,
        ]);
    }

    #[Test]
    public function me_returns_the_token_workspace_and_user(): void
    {
        $this->getJson('/api/v1/me', $this->auth())
            ->assertOk()
            ->assertJsonPath('data.workspace.id', $this->workspace->id)
            ->assertJsonPath('data.user.email', $this->user->email)
            ->assertJsonPath('data.token.name', 'pHpunit');
    }

    #[Test]
    public function invoices_are_scoped_to_the_token_workspace(): void
    {
        $this->invoice($this->workspace, 'INV-API-1');
        $this->invoice($this->workspace, 'INV-API-2');

        $other = Workspace::factory()->create();
        $other->users()->attach($this->user->id, ['role' => 'admin']);
        $this->invoice($other, 'INV-FOREIGN');

        $response = $this->getJson('/api/v1/invoices', $this->auth())->assertOk();

        $numbers = collect($response->json('data'))->pluck('invoice_no')->all();

        $this->assertContains('INV-API-1', $numbers);
        $this->assertContains('INV-API-2', $numbers);
        $this->assertNotContains('INV-FOREIGN', $numbers);
        $this->assertSame(2, $response->json('meta.total'));
    }

    #[Test]
    public function missing_and_malformed_tokens_are_rejected(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer not-a-token'])->assertUnauthorized();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer inv_abcdef_wrongsecret'])->assertUnauthorized();
    }

    #[Test]
    public function revoked_tokens_stop_working(): void
    {
        WorkspaceApiToken::query()->where('workspace_id', $this->workspace->id)->delete();

        $this->getJson('/api/v1/me', $this->auth())->assertUnauthorized();
    }

    #[Test]
    public function expired_tokens_are_rejected(): void
    {
        WorkspaceApiToken::query()->where('workspace_id', $this->workspace->id)
            ->update(['expires_at' => now()->subMinute()]);

        $this->getJson('/api/v1/me', $this->auth())->assertUnauthorized();
    }

    #[Test]
    public function tokens_are_rejected_when_the_plan_lacks_api_access(): void
    {
        Subscription::query()->where('workspace_id', $this->workspace->id)->delete();

        $this->getJson('/api/v1/me', $this->auth())->assertForbidden();
    }

    #[Test]
    public function a_token_without_the_required_ability_cannot_read_invoices(): void
    {
        $limited = WorkspaceApiToken::generate(
            $this->workspace->id,
            $this->user->id,
            'limited',
            ['profile.read']
        )['token'];

        $this->getJson('/api/v1/invoices', [
            'Authorization' => 'Bearer ' . $limited,
            'Accept' => 'application/json',
        ])->assertForbidden();

        $this->getJson('/api/v1/me', [
            'Authorization' => 'Bearer ' . $limited,
            'Accept' => 'application/json',
        ])->assertOk();
    }

    #[Test]
    public function successful_calls_record_last_used_at(): void
    {
        $record = WorkspaceApiToken::query()->where('workspace_id', $this->workspace->id)->firstOrFail();
        $this->assertNull($record->last_used_at);

        $this->getJson('/api/v1/me', $this->auth())->assertOk();

        $this->assertNotNull($record->fresh()->last_used_at);
    }
}

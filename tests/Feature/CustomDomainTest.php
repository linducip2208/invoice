<?php

namespace Tests\Feature;

use App\Contracts\DnsResolver;
use App\Models\CustomDomain;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CustomDomainTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Workspace $workspace;

    private object $resolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->workspace = Workspace::factory()->create();
        $this->user->workspaces()->attach($this->workspace->id, ['role' => 'admin']);
        session(['current_workspace_id' => $this->workspace->id]);

        config(['app.cname_target' => 'cname.invocely.app']);

        $this->resolver = new class implements DnsResolver
        {
            /** @var list<string> */
            public array $cname = [];

            /** @var list<string> */
            public array $txt = [];

            public bool $fail = false;

            public function cname(string $host): array
            {
                if ($this->fail) {
                    throw new \RuntimeException('dns down');
                }

                return $this->cname;
            }

            public function txt(string $host): array
            {
                if ($this->fail) {
                    throw new \RuntimeException('dns down');
                }

                return $this->txt;
            }
        };

        $this->app->instance(DnsResolver::class, $this->resolver);
    }

    private function domain(string $method = 'cname', string $hostname = 'billing.acme.test'): CustomDomain
    {
        return CustomDomain::create([
            'workspace_id' => $this->workspace->id,
            'hostname' => $hostname,
            'verification_method' => $method,
            'status' => 'pending',
        ]);
    }

    #[Test]
    public function a_matching_cname_verifies_the_domain(): void
    {
        $domain = $this->domain('cname');
        $this->resolver->cname = ['cname.invocely.app'];

        $this->actingAs($this->user)
            ->post(route('custom-domain.verify'))
            ->assertSessionHas('success');

        $domain->refresh();
        $this->assertSame('verified', $domain->status);
        $this->assertNotNull($domain->verified_at);
        $this->assertNotNull($domain->last_check_at);
    }

    #[Test]
    public function a_wrong_cname_marks_the_domain_failed(): void
    {
        $domain = $this->domain('cname');
        $this->resolver->cname = ['somewhere-else.test'];

        $this->actingAs($this->user)
            ->post(route('custom-domain.verify'))
            ->assertSessionHas('error');

        $domain->refresh();
        $this->assertSame('failed', $domain->status);
        $this->assertNull($domain->verified_at);
        $this->assertNotNull($domain->last_check_at);
    }

    #[Test]
    public function the_txt_challenge_must_match_the_stored_token(): void
    {
        $domain = $this->domain('txt');

        $this->resolver->txt = [$domain->verification_token];
        $this->actingAs($this->user)->post(route('custom-domain.verify'))->assertSessionHas('success');
        $this->assertSame('verified', $domain->fresh()->status);

        // Satu domain per workspace: hapus dulu, lalu uji token yang salah.
        $domain->delete();
        $other = $this->domain('txt', 'other.acme.test');
        $this->resolver->txt = ['wrong-token'];
        $this->actingAs($this->user)->post(route('custom-domain.verify'))->assertSessionHas('error');
        $this->assertSame('failed', $other->fresh()->status);
    }

    #[Test]
    public function a_dns_error_is_reported_without_a_500(): void
    {
        $domain = $this->domain('cname');
        $this->resolver->fail = true;

        $this->actingAs($this->user)
            ->post(route('custom-domain.verify'))
            ->assertSessionHas('error');

        $this->assertSame('failed', $domain->fresh()->status);
    }

    #[Test]
    public function a_hostname_cannot_be_claimed_by_two_workspaces(): void
    {
        $this->domain('cname');

        $otherWorkspace = Workspace::factory()->create();
        $otherUser = User::factory()->create();
        $otherUser->workspaces()->attach($otherWorkspace->id, ['role' => 'admin']);
        session(['current_workspace_id' => $otherWorkspace->id]);

        $this->actingAs($otherUser)
            ->post(route('custom-domain.store'), [
                'hostname' => 'billing.acme.test',
                'verification_method' => 'cname',
            ])
            ->assertSessionHasErrors('hostname');
    }

    #[Test]
    public function guests_cannot_manage_domains(): void
    {
        $this->post(route('custom-domain.verify'))->assertRedirect(route('login'));
    }
}

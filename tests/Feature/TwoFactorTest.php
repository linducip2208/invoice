<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserTwoFactorSecret;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use PHPUnit\Framework\Attributes\Test;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $workspace = Workspace::factory()->create();
        $this->user->workspaces()->attach($workspace->id, ['role' => 'admin']);
        session(['current_workspace_id' => $workspace->id]);

        $this->secret = (new Google2FA())->generateSecretKey();
    }

    private function enableTwoFactor(array $recoveryCodes = ['AAAA11111', 'BBBB22222']): void
    {
        UserTwoFactorSecret::create([
            'user_id' => $this->user->id,
            'secret_encrypted' => Crypt::encryptString($this->secret),
            'recovery_codes_encrypted' => array_map(fn ($c) => Crypt::encryptString($c), $recoveryCodes),
            'enabled_at' => now(),
        ]);

        $this->user->update(['two_factor_enabled' => true]);
    }

    private function otp(): string
    {
        return (new Google2FA())->getCurrentOtp($this->secret);
    }

    #[Test]
    public function setup_page_renders(): void
    {
        $this->actingAs($this->user)->get(route('2fa.show'))->assertOk();
    }

    #[Test]
    public function enabling_creates_a_pending_secret_without_activating_it(): void
    {
        $response = $this->actingAs($this->user)->post(route('2fa.enable'));

        $response->assertOk(); // setup view with secret + QR
        $tfa = UserTwoFactorSecret::where('user_id', $this->user->id)->firstOrFail();

        $this->assertNull($tfa->enabled_at);
        $this->assertNotEmpty($tfa->secret);
        $this->assertFalse((bool) $this->user->fresh()->two_factor_enabled);
    }

    #[Test]
    public function wrong_code_does_not_activate_two_factor(): void
    {
        $this->actingAs($this->user)->post(route('2fa.enable'));

        $this->actingAs($this->user)->post(route('2fa.confirm'), ['code' => '000000'])
            ->assertSessionHas('error');

        $this->assertNull(UserTwoFactorSecret::where('user_id', $this->user->id)->first()->enabled_at);
        $this->assertFalse((bool) $this->user->fresh()->two_factor_enabled);
    }

    #[Test]
    public function valid_code_activates_two_factor(): void
    {
        $this->actingAs($this->user)->post(route('2fa.enable'));

        $secret = UserTwoFactorSecret::where('user_id', $this->user->id)->firstOrFail()->secret;

        // Fresh instance: the test's cached $this->user object still holds the
        // pre-enable (null) twoFactorSecret relation from the previous request.
        $fresh = User::findOrFail($this->user->id);

        $this->actingAs($fresh)->post(route('2fa.confirm'), [
            'code' => (new Google2FA())->getCurrentOtp($secret),
        ])->assertRedirect(route('2fa.show'));

        $this->assertNotNull(UserTwoFactorSecret::where('user_id', $this->user->id)->first()->enabled_at);
        $this->assertTrue((bool) $this->user->fresh()->two_factor_enabled);
    }

    #[Test]
    public function login_diverts_to_the_challenge_and_leaves_the_user_guest(): void
    {
        $this->enableTwoFactor();

        $this->post(route('login'), ['email' => $this->user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.challenge'));

        $this->assertGuest();
        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('Verifikasi');
    }

    #[Test]
    public function a_wrong_challenge_code_keeps_the_user_signed_out(): void
    {
        $this->enableTwoFactor();

        $this->post(route('login'), ['email' => $this->user->email, 'password' => 'password']);

        $this->post(route('two-factor.verify'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    #[Test]
    public function valid_challenge_code_completes_the_login(): void
    {
        $this->enableTwoFactor();

        $this->post(route('login'), ['email' => $this->user->email, 'password' => 'password']);

        $this->post(route('two-factor.verify'), ['code' => $this->otp()])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($this->user);
        $this->assertNotNull(UserTwoFactorSecret::where('user_id', $this->user->id)->first()->last_used_at);
    }

    #[Test]
    public function recovery_code_logs_in_once_and_is_consumed(): void
    {
        $this->enableTwoFactor(['AAAA11111', 'BBBB22222']);

        // First use succeeds.
        $this->post(route('login'), ['email' => $this->user->email, 'password' => 'password']);
        $this->post(route('two-factor.verify'), ['recovery_code' => 'aaaa11111'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->user);

        $this->post(route('logout'));

        // Replaying the same code must fail.
        $this->post(route('login'), ['email' => $this->user->email, 'password' => 'password']);
        $this->post(route('two-factor.verify'), ['recovery_code' => 'AAAA11111'])
            ->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    #[Test]
    public function challenge_without_a_pending_login_redirects_to_login(): void
    {
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
    }

    #[Test]
    public function disabling_requires_the_password_and_clears_the_secret(): void
    {
        $this->enableTwoFactor();

        $this->actingAs($this->user)->post(route('2fa.disable'), ['password' => 'wrong-password'])
            ->assertSessionHasErrors('password');

        $this->assertDatabaseHas('user_2fa_secrets', ['user_id' => $this->user->id]);

        $this->actingAs($this->user)->post(route('2fa.disable'), ['password' => 'password']);

        $this->assertDatabaseMissing('user_2fa_secrets', ['user_id' => $this->user->id]);
        $this->assertFalse((bool) $this->user->fresh()->two_factor_enabled);
    }

    #[Test]
    public function regenerating_recovery_codes_requires_an_active_secret(): void
    {
        $this->actingAs($this->user)->post(route('2fa.recovery-codes'), ['password' => 'password'])
            ->assertSessionHas('error');
    }

    #[Test]
    public function user_without_two_factor_still_logs_in_normally(): void
    {
        $this->post(route('login'), ['email' => $this->user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($this->user);
    }
}

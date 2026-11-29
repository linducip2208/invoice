<?php

namespace Tests\Feature;

use App\Jobs\SendWebPushNotification;
use App\Models\AppNotification;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PwaVapid as PwaVapidService;
use App\Services\WebPushService;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

class WebPushTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://push.example.com/sub/abc123';

    // Valid P-256 point + 16-byte auth secret (what a browser hands us).
    private const P256DH = 'BIYvLR9OkSA6DJeJdkolXlRAqSQsZPF9w42bHcYItMmoImhVKbNfJy0GJ0CSq-uNjD2yiGbkV0aPGI_mlrsbJ_E';
    private const AUTH = 'DnBTn9gHOewzw88z-LMdjg';

    private function userWithWorkspace(): User
    {
        $user = User::factory()->create();
        $workspace = Workspace::factory()->create();
        $user->workspaces()->attach($workspace->id, ['role' => 'admin']);

        return $user;
    }

    private function payload(string $endpoint = self::ENDPOINT): array
    {
        return [
            'endpoint' => $endpoint,
            'keys' => ['p256dh' => 'p256dh-key', 'auth' => 'auth-token'],
            'contentEncoding' => 'aes128gcm',
        ];
    }

    #[Test]
    public function profile_page_shows_push_settings(): void
    {
        $response = $this->actingAs($this->userWithWorkspace())->get(route('profile.edit'));

        $response->assertOk();
        $response->assertSee('data-push-root', false);
        $response->assertSee('data-push-toggle', false);
        $response->assertSee(route('push.subscribe'), false);
    }

    #[Test]
    public function guest_cannot_subscribe(): void
    {
        $this->postJson(route('push.subscribe'), $this->payload())->assertUnauthorized();
        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    #[Test]
    public function authenticated_user_can_subscribe(): void
    {
        $user = $this->userWithWorkspace();

        $response = $this->actingAs($user)->postJson(route('push.subscribe'), $this->payload());

        $response->assertOk()->assertJson(['ok' => true]);
        $this->assertNotEmpty($response->json('publicKey'));

        $this->assertDatabaseHas('push_subscriptions', [
            'user_id' => $user->id,
            'endpoint_hash' => hash('sha256', self::ENDPOINT),
            'keys_p256dh' => 'p256dh-key',
            'keys_auth' => 'auth-token',
            'content_encoding' => 'aes128gcm',
        ]);
    }

    #[Test]
    public function subscribing_the_same_endpoint_twice_updates_instead_of_duplicating(): void
    {
        $user = $this->userWithWorkspace();

        $this->actingAs($user)->postJson(route('push.subscribe'), $this->payload())->assertOk();
        $this->actingAs($user)->postJson(route('push.subscribe'), array_merge($this->payload(), [
            'keys' => ['p256dh' => 'rotated-key', 'auth' => 'rotated-auth'],
        ]))->assertOk();

        $this->assertDatabaseCount('push_subscriptions', 1);
        $this->assertDatabaseHas('push_subscriptions', ['keys_p256dh' => 'rotated-key']);
    }

    #[Test]
    public function invalid_subscription_is_rejected(): void
    {
        $user = $this->userWithWorkspace();

        $this->actingAs($user)->postJson(route('push.subscribe'), [
            'endpoint' => 'http://insecure.example.com/sub',
            'keys' => [],
        ])->assertStatus(422);

        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    #[Test]
    public function unsubscribing_only_removes_the_current_users_endpoint(): void
    {
        $owner = $this->userWithWorkspace();
        $other = $this->userWithWorkspace();

        $this->actingAs($owner)->postJson(route('push.subscribe'), $this->payload())->assertOk();
        $this->actingAs($other)->postJson(route('push.subscribe'), $this->payload())->assertOk();

        // A different user cannot delete the owner's device.
        $this->actingAs($other)->deleteJson(route('push.unsubscribe'), [
            'endpoint' => self::ENDPOINT,
        ])->assertOk();

        $this->assertDatabaseCount('push_subscriptions', 1);

        $this->actingAs($owner)->deleteJson(route('push.unsubscribe'), [
            'endpoint' => self::ENDPOINT,
        ])->assertOk();

        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    #[Test]
    public function key_endpoint_provisions_and_returns_a_public_key(): void
    {
        $user = $this->userWithWorkspace();

        $first = $this->actingAs($user)->getJson(route('push.key'))->assertOk()->json('publicKey');
        $second = $this->actingAs($user)->getJson(route('push.key'))->assertOk()->json('publicKey');

        $this->assertNotEmpty($first);
        $this->assertSame($first, $second, 'keys must not rotate on every request');
    }

    #[Test]
    public function vapid_private_key_is_encrypted_at_rest(): void
    {
        $vapid = app(PwaVapidService::class);

        $this->assertTrue($vapid->ensureKeys());
        $this->assertFalse($vapid->ensureKeys(), 'second call must reuse the existing pair');
        $this->assertTrue($vapid->configured());

        $raw = DB::table('app_settings')
            ->where('key', PwaVapidService::PRIVATE_SETTING)
            ->value('value');

        $this->assertNotNull($raw);
        $this->assertStringNotContainsString($vapid->privateKey(), (string) $raw);
        $this->assertSame($vapid->privateKey(), decrypt(json_decode((string) $raw, true)));
    }

    #[Test]
    public function creating_an_in_app_notification_queues_a_web_push(): void
    {
        Queue::fake();
        $user = $this->userWithWorkspace();

        AppNotification::create([
            'workspace_id' => $user->workspaces()->first()->id,
            'user_id' => $user->id,
            'type' => 'invoice_paid',
            'title' => 'Invoice dibayar',
            'message' => 'INV-001 sudah lunas.',
            'action_url' => '/invoices/1',
        ]);

        Queue::assertPushed(SendWebPushNotification::class, function (SendWebPushNotification $job) use ($user) {
            return $job->userId === $user->id
                && $job->title === 'Invoice dibayar'
                && $job->url === '/invoices/1';
        });
    }

    #[Test]
    public function web_push_is_a_noop_when_the_user_has_no_devices(): void
    {
        $user = User::factory()->create();

        $this->assertSame(0, app(WebPushService::class)->sendToUser($user, 'Halo', 'Tes'));
    }

    #[Test]
    public function it_encrypts_and_delivers_a_push_then_prunes_expired_devices(): void
    {
        $user = User::factory()->create();
        app(PwaVapidService::class)->ensureKeys();

        foreach (['https://push.example.com/ok', 'https://push.example.com/gone'] as $endpoint) {
            $user->pushSubscriptions()->create([
                'endpoint' => $endpoint,
                'keys_p256dh' => self::P256DH,
                'keys_auth' => self::AUTH,
                'content_encoding' => 'aes128gcm',
            ]);
        }

        $client = new class implements ClientInterface
        {
            /** @var list<RequestInterface> */
            public array $requests = [];

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->requests[] = $request;
                $gone = str_contains((string) $request->getUri(), '/gone');

                return new Response($gone ? 410 : 201, [], $gone ? 'expired' : '');
            }
        };

        $sent = app(WebPushService::class)->useClient($client)
            ->sendToUser($user, 'Invoice dibayar', 'INV-001 sudah lunas.', '/invoices/1');

        $this->assertSame(1, $sent, 'only the healthy subscription counts as sent');
        $this->assertCount(2, $client->requests);

        foreach ($client->requests as $request) {
            $this->assertSame('POST', $request->getMethod());
            $this->assertSame('aes128gcm', $request->getHeaderLine('Content-Encoding'));
            $this->assertSame('3600', $request->getHeaderLine('TTL'));
            $this->assertStringStartsWith('vapid t=', $request->getHeaderLine('Authorization'));
            $this->assertNotSame('', (string) $request->getBody(), 'payload must be encrypted, not empty');
        }

        // 410 Gone means the device revoked the subscription.
        $this->assertDatabaseMissing('push_subscriptions', ['endpoint' => 'https://push.example.com/gone']);
        $this->assertDatabaseCount('push_subscriptions', 1);
    }
}

<?php

namespace Tests\Feature;

use App\Core\Notifications\Events\NotificationDispatchedEvent;
use App\Core\Notifications\Services\NotificationService;
use App\Core\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase14RealtimeAndEventsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    public function test_notification_service_dispatches_private_websocket_broadcast_event(): void
    {
        Event::fake([NotificationDispatchedEvent::class]);

        $admin = User::query()->where('email', 'admin@funaos.local')->firstOrFail();

        app(NotificationService::class)->send(
            recipient: $admin,
            title: 'Live Socket Alert',
            body: 'Invoice INV-100 is ready.',
            type: 'finance_alert',
            severity: 'info',
            actionUrl: '/invoicing',
        );

        Event::assertDispatched(NotificationDispatchedEvent::class, function (NotificationDispatchedEvent $event) use ($admin) {
            $channels = array_map(fn ($ch) => $ch->name, $event->broadcastOn());

            return $event->broadcastAs() === 'notification.dispatched'
                && in_array("private-user.{$admin->id}", $channels, true)
                && in_array("private-tenant.{$admin->tenant_id}", $channels, true)
                && $event->broadcastWith()['title'] === 'Live Socket Alert';
        });
    }

    public function test_websocket_channel_authorization_enforces_user_and_tenant_isolation(): void
    {
        Broadcast::extend('test_ws', fn () => new class extends Broadcaster
        {
            public function auth($request)
            {
                $channel = Str::after((string) $request->input('channel_name'), 'private-');

                return $this->verifyUserCanAccessChannel($request, $channel);
            }

            public function validAuthenticationResponse($request, $result)
            {
                return response()->json(['auth' => 'verified:'.$request->input('channel_name')]);
            }

            public function broadcast(array $channels, $event, array $payload = []) {}
        });

        config()->set('broadcasting.default', 'test_ws');
        config()->set('broadcasting.connections.test_ws', ['driver' => 'test_ws']);
        Broadcast::purge('test_ws');
        require base_path('routes/channels.php');

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->assertOk()->json('data.token');

        $admin = User::query()->where('email', 'admin@funaos.local')->firstOrFail();
        $analyst = User::query()->where('email', 'analyst@funaos.local')->firstOrFail();

        $otherTenant = Tenant::query()->create([
            'name' => 'Other Workspace',
            'slug' => 'other-ws',
            'plan' => 'starter',
            'status' => 'active',
        ]);

        // Unauthenticated broadcast auth is blocked
        $this->postJson('/broadcasting/auth', [
            'channel_name' => "private-user.{$admin->id}",
        ])->assertStatus(401);

        // Cross-user and cross-tenant private channels are rejected with 403
        $this->withToken($token)->postJson('/broadcasting/auth', [
            'channel_name' => "private-user.{$analyst->id}",
        ])->assertStatus(403);

        $this->withToken($token)->postJson('/broadcasting/auth', [
            'channel_name' => "private-tenant.{$otherTenant->id}",
        ])->assertStatus(403);

        // Own user and tenant private channels succeed
        $this->withToken($token)->postJson('/broadcasting/auth', [
            'channel_name' => "private-user.{$admin->id}",
        ])->assertOk()->assertJsonStructure(['auth']);

        $this->withToken($token)->postJson('/broadcasting/auth', [
            'channel_name' => "private-tenant.{$admin->tenant_id}",
        ])->assertOk()->assertJsonStructure(['auth']);
    }
}

<?php

namespace Tests\Feature;

use App\Core\Modules\Webhooks\Models\WebhookEndpoint;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModuleLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    public function test_core_module_cannot_be_disabled_or_uninstalled(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        $this->withToken($token)
            ->postJson('/api/v1/modules/core-platform/disable')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'CORE_MODULE_PROTECTED');

        $this->withToken($token)
            ->postJson('/api/v1/modules/core-iam/uninstall', ['policy' => 'retain_data'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'CORE_MODULE_PROTECTED');
    }

    public function test_webhooks_module_lifecycle_and_safe_uninstall(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        // Endpoints blocked while module is not installed
        $this->withToken($token)->getJson('/api/v1/webhooks')->assertStatus(403);

        // Install & enable webhooks module
        $this->withToken($token)->postJson('/api/v1/modules/webhooks/install')->assertOk();

        // Create a webhook record
        $this->withToken($token)->postJson('/api/v1/webhooks', [
            'name' => 'ERP Events Sink',
            'url' => 'https://example.com/hook',
            'events' => ['iam.user.created'],
        ])->assertStatus(201);

        $this->assertSame(1, WebhookEndpoint::query()->withoutGlobalScopes()->count());

        // Uninstall with retain_data preserves records
        $this->withToken($token)->postJson('/api/v1/modules/webhooks/uninstall', [
            'policy' => 'retain_data',
        ])->assertOk()
            ->assertJsonPath('data.policy', 'retain_data');

        $this->assertSame(1, WebhookEndpoint::query()->withoutGlobalScopes()->count());

        // Re-enable and attempt export_and_purge without exact confirmation -> blocked
        $this->withToken($token)->postJson('/api/v1/modules/webhooks/enable')->assertOk();
        $this->withToken($token)->postJson('/api/v1/modules/webhooks/uninstall', [
            'policy' => 'export_and_purge',
            'confirmation' => 'wrong',
        ])->assertStatus(422)
            ->assertJsonPath('error.code', 'CONFIRMATION_REQUIRED');

        // Exact confirmation exports snapshot & purges data
        $purge = $this->withToken($token)->postJson('/api/v1/modules/webhooks/uninstall', [
            'policy' => 'export_and_purge',
            'confirmation' => 'UNINSTALL webhooks',
        ])->assertOk();

        $this->assertCount(1, $purge->json('data.export_snapshot'));
        $this->assertSame(0, WebhookEndpoint::query()->withoutGlobalScopes()->count());
    }
}

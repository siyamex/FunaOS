<?php

namespace Tests\Feature;

use App\Core\Tenancy\Models\Company;
use App\Models\User;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase6PlatformTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    public function test_ai_assistant_enforces_permissions_and_approval_gates(): void
    {
        $adminToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        // Configure AI provider with encrypted API key (never returned)
        $this->withToken($adminToken)->postJson('/api/v1/ai/providers', [
            'provider' => 'gemini',
            'model_name' => 'gemini-2.5-pro',
            'api_key' => 'sk-test-secret-123',
        ])->assertStatus(201);

        $overview = $this->withToken($adminToken)->getJson('/api/v1/ai/overview')->assertOk()->json('data');
        $this->assertArrayNotHasKey('api_key_encrypted', $overview['providers'][0]);

        // Read-only prompt executes immediately
        $this->withToken($adminToken)->postJson('/api/v1/ai/prompt', [
            'prompt' => 'Show me inventory items below minimum stock',
        ])->assertOk()->assertJsonPath('data.status', 'executed');

        // Write action stages preview & requires approval
        $staged = $this->withToken($adminToken)->postJson('/api/v1/ai/prompt', [
            'prompt' => 'Create task Audit Q4 Tax Returns',
        ])->assertOk()->assertJsonPath('data.status', 'preview_pending_approval')->json('data');

        $this->withToken($adminToken)->postJson("/api/v1/ai/actions/{$staged['id']}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'executed');

        // Analyst without projects.boards.manage or ai.assistant.use must be denied
        $analystToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'analyst@funaos.local',
            'password' => 'Analyst@123456',
        ])->json('data.token');

        $this->withToken($analystToken)->postJson('/api/v1/ai/prompt', [
            'prompt' => 'Create task Unauthorized Task',
        ])->assertStatus(403);
    }

    public function test_workflows_dry_run_idempotency_nocode_app_builder_and_bi_reports(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        // 1. AI Workflow Draft -> Create -> Dry Run -> Publish -> Idempotent Execute
        $draft = $this->withToken($token)->postJson('/api/v1/ai/draft-workflow', [
            'description' => 'When a new employee joins, notify HR and create onboarding task',
        ])->assertOk()->json('data');

        $wf = $this->withToken($token)->postJson('/api/v1/workflows', $draft)->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/workflows/{$wf['id']}/execute", [
            'dry_run' => true,
            'payload' => ['status' => 'active'],
        ])->assertStatus(201)->assertJsonPath('data.is_dry_run', true);

        $this->withToken($token)->postJson("/api/v1/workflows/{$wf['id']}/publish")->assertOk();

        $exec1 = $this->withToken($token)->postJson("/api/v1/workflows/{$wf['id']}/execute", [
            'idempotency_key' => 'wf-idem-001',
            'payload' => ['status' => 'active'],
        ])->assertStatus(201)->json('data');

        $exec2 = $this->withToken($token)->postJson("/api/v1/workflows/{$wf['id']}/execute", [
            'idempotency_key' => 'wf-idem-001',
            'payload' => ['status' => 'active'],
        ])->assertStatus(201)->json('data');

        $this->assertSame($exec1['id'], $exec2['id']);

        // 2. Visual No-Code App Builder: Create Custom App + Validated Record
        $app = $this->withToken($token)->postJson('/api/v1/app-builder/apps', [
            'name' => 'Fleet Vehicles',
            'fields_schema' => [
                ['name' => 'plate_number', 'label' => 'Plate Number', 'type' => 'text', 'required' => true],
                ['name' => 'mileage', 'label' => 'Mileage', 'type' => 'integer', 'required' => false],
            ],
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/app-builder/apps/{$app['id']}/records", [
            'data' => ['mileage' => 12000],
        ])->assertStatus(422); // missing required plate_number

        $this->withToken($token)->postJson("/api/v1/app-builder/apps/{$app['id']}/records", [
            'data' => ['plate_number' => 'MV-9921', 'mileage' => 12000],
        ])->assertStatus(201);

        // 3. BI Report Builder
        $report = $this->withToken($token)->postJson('/api/v1/reports/run', [
            'data_source' => 'stock_quants',
            'config' => ['sum_field' => 'quantity_on_hand'],
        ])->assertOk()->json('data');

        $this->assertSame(1, $report['summary']['row_count']);
    }
}

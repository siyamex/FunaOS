<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase11SaasSearchAiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    private function adminToken(): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->assertOk()->json('data.token');
    }

    public function test_saas_tenant_export_and_suspension_lifecycle(): void
    {
        $token = $this->adminToken();

        $overview = $this->withToken($token)->getJson('/api/v1/saas/overview')->assertOk()->json('data');
        $currentTenantId = $overview['current_subscription']['tenant_id'];

        // Admin cannot suspend own active tenant
        $this->withToken($token)->patchJson("/api/v1/saas/tenants/{$currentTenantId}/status", [
            'status' => 'suspended',
        ])->assertStatus(422)->assertJsonPath('error.code', 'CANNOT_SUSPEND_CURRENT_TENANT');

        // Provision a secondary tenant, export it, and suspend it
        $provisioned = $this->withToken($token)->postJson('/api/v1/saas/tenants', [
            'tenant_name' => 'Blue Lagoon Org',
            'company_name' => 'Blue Lagoon HQ',
            'company_code' => 'BL-HQ',
            'currency_code' => 'USD',
            'admin_name' => 'Samir Boss',
            'admin_email' => 'samir@bluelagoon.test',
            'admin_password' => 'Secure@12345',
            'plan_code' => 'growth',
        ])->assertStatus(201)->json('data');

        $newTenantId = $provisioned['tenant']['id'];

        $export = $this->withToken($token)->getJson("/api/v1/saas/tenants/{$newTenantId}/export")
            ->assertOk()
            ->json('data');

        $this->assertSame('Blue Lagoon Org', $export['tenant']['name']);
        $this->assertArrayNotHasKey('password', $export['users'][0]);
        $this->assertArrayNotHasKey('mfa_secret', $export['users'][0]);

        $this->withToken($token)->patchJson("/api/v1/saas/tenants/{$newTenantId}/status", [
            'status' => 'suspended',
        ])->assertOk()->assertJsonPath('data.status', 'suspended');
    }

    public function test_universal_search_and_ai_assistant_cover_verticals_and_crm_pipeline(): void
    {
        $token = $this->adminToken();

        $this->withToken($token)->postJson('/api/v1/assets', [
            'asset_tag' => 'GEN-99',
            'name' => 'Backup Generator Alpha',
            'category' => 'facility',
        ])->assertStatus(201);

        $this->withToken($token)->postJson('/api/v1/grants/programs', [
            'grant_code' => 'GRT-SEARCH',
            'title' => 'Coral Reef Restoration',
            'donor_name' => 'Ocean Trust',
            'total_awarded' => 25000,
            'currency_code' => 'USD',
            'start_date' => '2026-01-01',
            'restricted' => true,
        ])->assertStatus(201);

        $this->withToken($token)->postJson('/api/v1/education/courses', [
            'course_code' => 'BIO-202',
            'title' => 'Marine Ecology',
            'credits' => 3,
            'tuition_fee' => 500,
            'instructor_name' => 'Dr. Reef',
        ])->assertStatus(201);

        $this->withToken($token)->postJson('/api/v1/healthcare/patients', [
            'mrn' => 'MRN-SEARCH-1',
            'full_name' => 'Nadia Clinic',
        ])->assertStatus(201);

        foreach ([
            ['GEN-99', 'asset'],
            ['Coral Reef', 'grant'],
            ['Marine Ecology', 'course'],
            ['Nadia Clinic', 'patient'],
        ] as [$q, $expectedType]) {
            $hits = $this->withToken($token)->getJson('/api/v1/search?q=' . urlencode($q))->assertOk()->json('data');
            $this->assertTrue(
                collect($hits)->contains(fn ($r) => $r['type'] === $expectedType),
                "Expected search type {$expectedType} for query {$q}",
            );
        }

        // AI assistant grant utilization summary tool
        $grantAi = $this->withToken($token)->postJson('/api/v1/ai/prompt', [
            'prompt' => 'Summarize donor grants utilization',
        ])->assertOk()->json('data');

        $this->assertSame('query_grants_utilization', $grantAi['tool_name']);
        $this->assertSame(0, Decimal::comp((string) $grantAi['result_payload']['total_awarded'], '25000'));

        // AI assistant CRM pipeline summary tool
        $crmAi = $this->withToken($token)->postJson('/api/v1/ai/prompt', [
            'prompt' => 'Show me CRM pipeline opportunities forecast',
        ])->assertOk()->json('data');

        $this->assertSame('query_crm_pipeline_summary', $crmAi['tool_name']);
        $this->assertArrayHasKey('open_opportunities', $crmAi['result_payload']);
    }
}

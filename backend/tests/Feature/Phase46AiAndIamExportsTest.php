<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase46AiAndIamExportsTest extends TestCase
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

    public function test_ai_action_reject_workflow_and_filtered_logs_csv_export(): void
    {
        $token = $this->adminToken();

        $pending = $this->withToken($token)->postJson('/api/v1/ai/prompt', [
            'prompt' => 'Create task =SUM(A1) Security Review',
        ])->assertOk()->json('data');

        $this->assertSame('preview_pending_approval', $pending['status']);

        $rejected = $this->withToken($token)->postJson("/api/v1/ai/actions/{$pending['id']}/reject")
            ->assertOk()
            ->json('data');
        $this->assertSame('rejected', $rejected['status']);

        // Re-rejecting non-pending action is blocked
        $this->withToken($token)->postJson("/api/v1/ai/actions/{$pending['id']}/reject")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'INVALID_AI_ACTION_STATE');

        $res = $this->withToken($token)->get('/api/v1/ai/logs/export?status=rejected');
        $res->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('content-type'));

        $csv = $res->streamedContent();
        $this->assertStringContainsString('Tool Name', $csv);
        $this->assertStringContainsString('rejected', $csv);
        $this->assertStringContainsString('Security Review', $csv);

        $rejAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=ai.action.rejected')
            ->assertOk()->json('data');
        $this->assertNotEmpty($rejAudit['items'] ?? $rejAudit);

        $expAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=ai.logs.exported')
            ->assertOk()->json('data');
        $this->assertNotEmpty($expAudit['items'] ?? $expAudit);
    }

    public function test_iam_users_access_matrix_csv_export_and_audit(): void
    {
        $token = $this->adminToken();
        $companies = $this->withToken($token)->getJson('/api/v1/bootstrap')
            ->assertOk()->json('data.companies');

        $this->withToken($token)->postJson('/api/v1/iam/users', [
            'name' => '=HYPERLINK("bad") Auditor46',
            'email' => 'auditor46@funaos.local',
            'password' => 'StrongPass#46',
            'company_ids' => [$companies[0]['id']],
        ])->assertStatus(201);

        $res = $this->withToken($token)->get('/api/v1/iam/users/export?q=auditor46');
        $res->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('content-type'));

        $csv = $res->streamedContent();
        $this->assertStringContainsString('MFA Enabled', $csv);
        $this->assertStringContainsString('Assigned Roles', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('auditor46@funaos.local', $csv);
        $this->assertStringNotContainsString('admin@funaos.local', $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=iam.users.exported')
            ->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }
}

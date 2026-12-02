<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase41WorkflowAndDataImportTest extends TestCase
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

    public function test_workflow_unpublish_executions_csv_export_and_audit_trail(): void
    {
        $token = $this->adminToken();

        $draft = $this->withToken($token)->postJson('/api/v1/ai/draft-workflow', [
            'description' => 'When an invoice is overdue, send reminder email',
        ])->assertOk()->json('data');

        $draft['name'] = '=SUM(A1) Overdue Reminder';

        $wf = $this->withToken($token)->postJson('/api/v1/workflows', $draft)
            ->assertStatus(201)
            ->json('data');

        $published = $this->withToken($token)->postJson("/api/v1/workflows/{$wf['id']}/publish")
            ->assertOk()
            ->json('data');
        $this->assertTrue($published['is_published']);

        $this->withToken($token)->postJson("/api/v1/workflows/{$wf['id']}/execute", [
            'dry_run' => true,
            'payload' => ['status' => 'active'],
        ])->assertStatus(201);

        $this->withToken($token)->postJson("/api/v1/workflows/{$wf['id']}/execute", [
            'idempotency_key' => 'phase41-exec-1',
            'payload' => ['status' => 'active'],
        ])->assertStatus(201);

        $unpublished = $this->withToken($token)->postJson("/api/v1/workflows/{$wf['id']}/unpublish")
            ->assertOk()
            ->json('data');
        $this->assertFalse($unpublished['is_published']);

        $res = $this->withToken($token)->get("/api/v1/workflows/{$wf['id']}/executions/export");
        $res->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('content-type'));

        $csv = $res->streamedContent();
        $this->assertStringContainsString('Execution ID', $csv);
        $this->assertStringContainsString("'=SUM(A1) Overdue Reminder", $csv);
        $this->assertStringContainsString('dry_run', $csv);
        $this->assertStringContainsString('live', $csv);
        $this->assertStringContainsString('phase41-exec-1', $csv);

        $unpubAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=workflow.unpublished')
            ->assertOk()->json('data');
        $this->assertNotEmpty($unpubAudit['items'] ?? $unpubAudit);

        $exportAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=workflow.executions.exported')
            ->assertOk()->json('data');
        $this->assertNotEmpty($exportAudit['items'] ?? $exportAudit);
    }

    public function test_data_import_batch_validation_report_csv_export_and_audit_trail(): void
    {
        $token = $this->adminToken();

        $csvInput = "Partner Name,Email,Phone\n"
            . "Northstar Duplicate,procurement@northstar.example,+1-555-0001\n"
            . "=ImportCo,sales@importco.example,+960-330-2211\n"
            . ",missing-name@example.test,+1-555-9999\n";

        $batch = $this->withToken($token)->postJson('/api/v1/data-import/preview', [
            'entity_type' => 'contacts',
            'csv_text' => $csvInput,
            'field_map' => [
                'Partner Name' => 'name',
                'Email' => 'email',
                'Phone' => 'phone',
            ],
        ])->assertStatus(201)->json('data');

        $res = $this->withToken($token)->get("/api/v1/data-import/batches/{$batch['id']}/export");
        $res->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('content-type'));

        $csv = $res->streamedContent();
        $this->assertStringContainsString('Validation Status', $csv);
        $this->assertStringContainsString('valid', $csv);
        $this->assertStringContainsString('duplicate', $csv);
        $this->assertStringContainsString('error', $csv);
        $this->assertStringContainsString('=ImportCo', $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=data_import.batch.exported')
            ->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }
}

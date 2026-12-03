<?php

namespace Tests\Feature;

use App\Core\Modules\Webhooks\Models\WebhookDelivery;
use App\Core\Tenancy\Models\Tenant;
use App\Modules\Workflow\Models\WorkflowExecution;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase62WaveCPlatformAutomationTest extends TestCase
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

    public function test_domain_event_bus_triggers_workflow_and_webhook_delivery_and_bi_grouping(): void
    {
        $token = $this->adminToken();
        $this->withToken($token)->postJson('/api/v1/modules/webhooks/install')->assertOk();
        $this->withToken($token)->postJson('/api/v1/modules/webhooks/enable')->assertOk();

        Http::fake([
            'https://hooks.example.test/*' => Http::response(['ok' => true], 200),
        ]);

        $this->withToken($token)->postJson('/api/v1/webhooks', [
            'name' => 'Invoice Posted ERP Hook',
            'url' => 'https://hooks.example.test/invoices',
            'events' => ['invoice.posted'],
        ])->assertCreated();

        $wfRes = $this->withToken($token)->postJson('/api/v1/workflows', [
            'name' => 'High Value Invoice Flow',
            'trigger_event' => 'invoice.posted',
            'is_published' => true,
            'nodes' => [
                ['id' => 'c1', 'type' => 'condition', 'config' => ['field' => 'grand_total', 'operator' => 'gt', 'value' => 100]],
                ['id' => 'n1', 'type' => 'send_notification', 'config' => ['title' => 'Large Invoice Posted', 'body' => 'Check AR balance']],
            ],
        ])->assertCreated();
        $workflowId = $wfRes->json('data.id');

        $customerId = $this->withToken($token)->postJson('/api/v1/contacts', [
            'type' => 'company',
            'is_customer' => true,
            'name' => 'Beta Logistics',
            'email' => 'ap@betalogistics.test',
        ])->assertCreated()->json('data.id');

        $invRes = $this->withToken($token)->postJson('/api/v1/invoicing/invoices', [
            'contact_id' => $customerId,
            'invoice_type' => 'customer_invoice',
            'lines' => [
                ['description' => 'Freight SLA Retainer', 'quantity' => 1, 'unit_price' => 450, 'tax_rate_percent' => 0],
            ],
        ])->assertCreated();
        $invId = $invRes->json('data.id');

        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$invId}/post")->assertOk();

        $this->assertTrue(
            WorkflowExecution::query()
                ->where('workflow_id', $workflowId)
                ->where('status', 'completed')
                ->where('is_dry_run', false)
                ->exists(),
        );

        $this->assertSame(1, WebhookDelivery::query()->where('event_name', 'invoice.posted')->where('delivered', true)->count());
        $deliveries = $this->withToken($token)->getJson('/api/v1/webhooks/deliveries')->assertOk()->json('data');
        $this->assertCount(1, $deliveries);
        $this->assertSame($invId, $deliveries[0]['payload']['id']);

        $report = $this->withToken($token)->postJson('/api/v1/reports/run', [
            'data_source' => 'invoices',
            'config' => ['group_by' => 'status', 'sum_field' => 'grand_total'],
        ])->assertOk()->json('data');

        $this->assertSame('450.00', $report['summary']['grouped_totals']['posted']);
    }

    public function test_app_builder_data_import_rollback_ai_draft_invoice_and_saas_quota(): void
    {
        $token = $this->adminToken();
        $tenant = Tenant::query()->firstOrFail();

        // 1. App Builder typed validation + update + delete
        $appId = $this->withToken($token)->postJson('/api/v1/app-builder/apps', [
            'name' => 'Fleet Inspections',
            'default_view' => 'kanban',
            'fields_schema' => [
                ['name' => 'plate', 'label' => 'Plate Number', 'type' => 'text', 'required' => true],
                ['name' => 'mileage', 'label' => 'Mileage', 'type' => 'integer', 'required' => true],
                ['name' => 'passed', 'label' => 'Passed', 'type' => 'boolean', 'required' => false],
            ],
        ])->assertCreated()->json('data.id');

        $this->withToken($token)->postJson("/api/v1/app-builder/apps/{$appId}/records", [
            'data' => ['plate' => 'TRK-99', 'mileage' => 'not-an-int'],
        ])->assertStatus(422);

        $recId = $this->withToken($token)->postJson("/api/v1/app-builder/apps/{$appId}/records", [
            'data' => ['plate' => 'TRK-99', 'mileage' => '12400', 'passed' => 'true'],
        ])->assertCreated()->json('data.id');

        $this->withToken($token)->patchJson("/api/v1/app-builder/apps/{$appId}/records/{$recId}", [
            'data' => ['mileage' => 12650],
        ])->assertOk()->assertJsonPath('data.data.mileage', 12650);

        $this->withToken($token)->deleteJson("/api/v1/app-builder/apps/{$appId}/records/{$recId}")->assertOk();

        // 2. Data Import employees + commit + rollback
        $batchId = $this->withToken($token)->postJson('/api/v1/data-import/preview', [
            'entity_type' => 'employees',
            'csv_text' => "employee_code,full_name,work_email,job_title,base_salary\nIMP-01,Nadia Khan,nadia@funa.test,Analyst,4200",
        ])->assertCreated()->json('data.id');

        $this->withToken($token)->postJson("/api/v1/data-import/batches/{$batchId}/commit")
            ->assertOk()
            ->assertJsonPath('data.committed_count', 1);

        $this->assertDatabaseHas('employees', ['employee_code' => 'IMP-01']);

        $this->withToken($token)->postJson("/api/v1/data-import/batches/{$batchId}/rollback")
            ->assertOk()
            ->assertJsonPath('data.status', 'rolled_back');

        $this->assertDatabaseMissing('employees', ['employee_code' => 'IMP-01']);

        // 3. AI Assistant draft_customer_invoice + provider connectivity test
        $this->withToken($token)->postJson('/api/v1/contacts', [
            'type' => 'company',
            'is_customer' => true,
            'name' => 'Helios Studio',
            'email' => 'billing@helios.test',
        ])->assertCreated();

        $aiLog = $this->withToken($token)->postJson('/api/v1/ai/prompt', [
            'prompt' => 'Draft customer invoice for Helios Studio for 780',
        ])->assertOk()->json('data');

        $this->assertSame('draft_customer_invoice', $aiLog['tool_name']);
        $this->assertSame('preview_pending_approval', $aiLog['status']);

        $approved = $this->withToken($token)->postJson("/api/v1/ai/actions/{$aiLog['id']}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'executed')
            ->json('data');
        $this->assertNotEmpty($approved['result_payload']['draft_invoice']['id']);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'OK']]],
            ], 200),
        ]);

        $providerId = $this->withToken($token)->postJson('/api/v1/ai/providers', [
            'provider' => 'openai',
            'model_name' => 'gpt-4o-mini',
            'api_key' => 'sk-test-1234567890',
        ])->assertCreated()->json('data.id');

        $this->withToken($token)->postJson("/api/v1/ai/providers/{$providerId}/test")
            ->assertOk()
            ->assertJsonPath('data.reachable', true);

        // 4. SaaS quota enforcement when downgraded to starter and company count >= max_companies (1)
        $this->withToken($token)->postJson("/api/v1/saas/tenants/{$tenant->id}/plan", [
            'plan_code' => 'starter',
        ])->assertOk();

        $this->withToken($token)->postJson('/api/v1/companies', [
            'name' => 'Blocked Second Entity',
            'code' => 'ENT-2',
            'currency_code' => 'USD',
            'locale' => 'en',
            'timezone' => 'UTC',
            'country_code' => 'US',
        ])->assertStatus(422)->assertJsonPath('error.code', 'QUOTA_EXCEEDED');
    }
}

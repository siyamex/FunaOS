<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase48AdminAndRolesExportsTest extends TestCase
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

    public function test_companies_modules_and_iam_roles_csv_exports_with_audit_logs(): void
    {
        $token = $this->adminToken();

        // 1. Companies directory CSV export + formula sanitization
        $this->withToken($token)->postJson('/api/v1/companies', [
            'name' => '=SUM(A1) Euro Branch',
            'code' => 'EURO48',
            'currency_code' => 'EUR',
            'locale' => 'en',
            'timezone' => 'UTC',
            'country_code' => 'DE',
        ])->assertStatus(201);

        $compRes = $this->withToken($token)->get('/api/v1/companies/export');
        $compRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $compRes->headers->get('content-type'));

        $compCsv = $compRes->streamedContent();
        $this->assertStringContainsString('Departments', $compCsv);
        $this->assertStringContainsString('EURO48', $compCsv);
        $this->assertStringContainsString("'=SUM(A1) Euro Branch", $compCsv);

        $compAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=companies.exported')
            ->assertOk()->json('data');
        $this->assertNotEmpty($compAudit['items'] ?? $compAudit);

        // 2. Modules registry CSV export
        $modRes = $this->withToken($token)->get('/api/v1/modules/export');
        $modRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $modRes->headers->get('content-type'));

        $modCsv = $modRes->streamedContent();
        $this->assertStringContainsString('Dependencies', $modCsv);
        $this->assertStringContainsString('core-platform', $modCsv);
        $this->assertStringContainsString('accounting', $modCsv);

        $modAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=modules.registry.exported')
            ->assertOk()->json('data');
        $this->assertNotEmpty($modAudit['items'] ?? $modAudit);

        // 3. IAM Roles & Permissions matrix CSV export
        $this->withToken($token)->postJson('/api/v1/iam/roles', [
            'name' => '=HYPERLINK("bad") Compliance48',
            'description' => 'Read-only audit verifier',
            'permissions' => [['key' => 'core.audit.view', 'scope' => 'all']],
        ])->assertStatus(201);

        $roleRes = $this->withToken($token)->get('/api/v1/iam/roles/export');
        $roleRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $roleRes->headers->get('content-type'));

        $roleCsv = $roleRes->streamedContent();
        $this->assertStringContainsString('Permission Keys', $roleCsv);
        $this->assertStringContainsString("'=HYPERLINK", $roleCsv);
        $this->assertStringContainsString('core.audit.view', $roleCsv);

        $roleAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=iam.roles.exported')
            ->assertOk()->json('data');
        $this->assertNotEmpty($roleAudit['items'] ?? $roleAudit);
    }
}

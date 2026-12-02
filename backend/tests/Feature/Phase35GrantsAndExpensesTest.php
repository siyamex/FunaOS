<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase35GrantsAndExpensesTest extends TestCase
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

    public function test_grant_status_lifecycle_blocks_closed_disbursements_and_exports_donor_csv(): void
    {
        $token = $this->adminToken();

        $program = $this->withToken($token)->postJson('/api/v1/grants/programs', [
            'grant_code' => 'GRT-3501',
            'title' => '=Water Resilience Grant',
            'donor_name' => 'Global Relief',
            'total_awarded' => 10000,
            'start_date' => '2026-01-01',
            'restricted' => true,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/grants/programs/{$program['id']}/disbursements", [
            'purpose' => 'Solar Pump',
            'beneficiary_name' => 'Island Council A',
            'amount' => 2500,
        ])->assertStatus(201);

        // Close grant program -> further disbursements rejected cleanly
        $closed = $this->withToken($token)
            ->patchJson("/api/v1/grants/programs/{$program['id']}/status", ['status' => 'closed'])
            ->assertOk()
            ->json('data');

        $this->assertSame('closed', $closed['status']);
        $this->assertSame(0, Decimal::comp((string) $closed['remaining_balance'], '7500'));

        $this->withToken($token)->postJson("/api/v1/grants/programs/{$program['id']}/disbursements", [
            'purpose' => 'Late Purchase',
            'beneficiary_name' => 'Island Council B',
            'amount' => 500,
        ])->assertStatus(422)->assertJsonPath('error.code', 'GRANT_NOT_ACTIVE');

        // Export Donor Utilization CSV with formula neutralization
        $csvResp = $this->withToken($token)->get('/api/v1/grants/export');
        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));
        $csv = $csvResp->streamedContent();
        $this->assertStringContainsString('GRT-3501', $csv);
        $this->assertStringContainsString("'=Water Resilience Grant", $csv);
        $this->assertStringContainsString('25.00', $csv); // 2500 / 10000 = 25.00%

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=grants.program.status_updated')->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }

    public function test_expenses_claims_csv_export_filters_and_sanitizes(): void
    {
        $token = $this->adminToken();

        $c1 = $this->withToken($token)->postJson('/api/v1/expenses/claims', [
            'category' => 'travel',
            'description' => '+Airfare formula test',
            'amount' => 450,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson('/api/v1/expenses/claims', [
            'category' => 'software',
            'description' => 'Cloud IDE license',
            'amount' => 120,
        ])->assertStatus(201);

        $this->withToken($token)->postJson("/api/v1/expenses/claims/{$c1['id']}/approve")->assertOk();

        $csvResp = $this->withToken($token)->get('/api/v1/expenses/claims/export?status=posted&category=travel');
        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));
        $csv = $csvResp->streamedContent();
        $this->assertStringContainsString($c1['claim_number'], $csv);
        $this->assertStringContainsString("'+Airfare formula test", $csv);
        $this->assertStringNotContainsString('Cloud IDE license', $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=expenses.claims.exported')->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }
}

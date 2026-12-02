<?php

namespace Tests\Feature;

use App\Modules\Helpdesk\Models\HelpdeskTicket;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase34CrmForecastAndHelpdeskSlaTest extends TestCase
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

    public function test_crm_board_computes_weighted_forecast_and_exports_csv(): void
    {
        $token = $this->adminToken();
        $board0 = $this->withToken($token)->getJson('/api/v1/crm/board')->assertOk()->json('data');
        $stages = collect($board0['pipeline']['stages']);
        $firstStage = $stages->first();
        $wonStage = $stages->firstWhere('is_won', true);

        $this->withToken($token)->postJson('/api/v1/crm/leads', [
            'title' => '=Formula Opportunity',
            'expected_revenue' => 10000,
            'stage_id' => $firstStage['id'],
        ])->assertStatus(201);

        $wonLead = $this->withToken($token)->postJson('/api/v1/crm/leads', [
            'title' => 'Enterprise Renewal',
            'expected_revenue' => 5000,
            'stage_id' => $wonStage['id'],
        ])->assertStatus(201)->json('data');

        $this->assertSame('won', $wonLead['status']);

        $board = $this->withToken($token)->getJson('/api/v1/crm/board')->assertOk()->json('data');
        $this->assertSame('10000.00', $board['forecast']['open_value']);
        $this->assertSame('1500.00', $board['forecast']['weighted_forecast']); // 10000 * 15% = 1500
        $this->assertSame('5000.00', $board['forecast']['won_value']);
        $this->assertSame(1, $board['forecast']['open_count']);
        $this->assertSame(1, $board['forecast']['won_count']);

        $csvResp = $this->withToken($token)->get('/api/v1/crm/export');
        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));
        $csv = $csvResp->streamedContent();
        $this->assertStringContainsString('Weighted Forecast', $csv);
        $this->assertStringContainsString("'=Formula Opportunity", $csv);
        $this->assertStringContainsString('1500.00', $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=crm.leads.exported')->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }

    public function test_helpdesk_sla_summary_detects_breaches_and_exports_csv(): void
    {
        $token = $this->adminToken();

        $t1 = $this->withToken($token)->postJson('/api/v1/helpdesk/tickets', [
            'subject' => '=Urgent P1 Outage',
            'description' => 'Gateway unresponsive',
            'priority' => 'urgent',
        ])->assertStatus(201)->json('data');

        // Backdate SLA deadline to trigger active breach
        HelpdeskTicket::query()->withoutGlobalScopes()->where('id', $t1['id'])->update([
            'sla_due_at' => now()->subHours(2),
        ]);

        $t2 = $this->withToken($token)->postJson('/api/v1/helpdesk/tickets', [
            'subject' => 'General How-To',
            'description' => 'Need onboarding docs',
            'priority' => 'low',
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/helpdesk/tickets/{$t2['id']}/stage", [
            'stage' => 'resolved',
            'csat_rating' => 5,
        ])->assertOk();

        $tickets = collect($this->withToken($token)->getJson('/api/v1/helpdesk/tickets')->assertOk()->json('data'));
        $this->assertTrue($tickets->firstWhere('id', $t1['id'])['sla_breached']);
        $this->assertFalse($tickets->firstWhere('id', $t2['id'])['sla_breached']);

        $sla = $this->withToken($token)->getJson('/api/v1/helpdesk/sla-summary')->assertOk()->json('data');
        $this->assertSame(2, $sla['total_tickets']);
        $this->assertSame(1, $sla['open_tickets']);
        $this->assertSame(1, $sla['resolved_tickets']);
        $this->assertSame(1, $sla['sla_breached_count']);
        $this->assertSame('50.00', $sla['sla_compliance_percent']);
        $this->assertSame('5.00', $sla['avg_csat']);

        $csvResp = $this->withToken($token)->get('/api/v1/helpdesk/tickets/export');
        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));
        $csv = $csvResp->streamedContent();
        $this->assertStringContainsString('SLA Breached', $csv);
        $this->assertStringContainsString("'=Urgent P1 Outage", $csv);
        $this->assertStringContainsString('yes', $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=helpdesk.tickets.exported')->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }
}

<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase26PayrollCsvAndPortalTicketTest extends TestCase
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

    public function test_payroll_bank_disbursement_csv_export_sanitizes_formulas(): void
    {
        $token = $this->adminToken();

        $this->withToken($token)->postJson('/api/v1/hr/employees', [
            'employee_code' => 'EMP-CSV-1',
            'full_name' => '=SUM(1+1) Evil',
            'work_email' => 'csv.emp@funaos.test',
            'job_title' => 'Controller',
            'hire_date' => '2026-01-01',
            'base_salary' => 4000,
        ])->assertStatus(201);

        $run = $this->withToken($token)->postJson('/api/v1/payroll/runs', [
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
        ])->assertStatus(201)->json('data');

        $response = $this->withToken($token)->get("/api/v1/payroll/runs/{$run['id']}/export")
            ->assertOk();

        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $csv = $response->streamedContent();
        $this->assertStringContainsString('employee_code,full_name,work_email', $csv);
        $this->assertStringContainsString("'=SUM(1+1) Evil", $csv);
        $this->assertStringContainsString('EMP-CSV-1', $csv);
    }

    public function test_partner_portal_returns_balances_and_accepts_self_service_ticket(): void
    {
        $token = $this->adminToken();
        $contacts = $this->withToken($token)->getJson('/api/v1/contacts')->assertOk()->json('data');
        $partnerId = $contacts[0]['id'];

        $inv = $this->withToken($token)->postJson('/api/v1/invoicing/invoices', [
            'invoice_type' => 'customer_invoice',
            'contact_id' => $partnerId,
            'lines' => [['description' => 'Portal Support Fee', 'quantity' => 1, 'unit_price' => 275, 'tax_rate_percent' => 0]],
        ])->assertStatus(201)->json('data');
        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$inv['id']}/post")->assertOk();

        $ticket = $this->withToken($token)->postJson('/api/v1/portal/tickets', [
            'contact_id' => $partnerId,
            'subject' => 'Need copy of signed SLA PDF',
            'description' => 'Please attach SLA renewal PDF to portal.',
            'priority' => 'high',
        ])->assertStatus(201)->json('data');

        $this->assertSame('new', $ticket['stage']);
        $this->assertSame($partnerId, $ticket['contact_id']);

        $summary = $this->withToken($token)->getJson("/api/v1/portal/summary?contact_id={$partnerId}")
            ->assertOk()
            ->json('data');

        $this->assertSame('275.00', $summary['balance_summary']['open_receivable']);
        $this->assertSame('0.00', $summary['balance_summary']['open_payable']);
        $this->assertNotNull(collect($summary['tickets'])->firstWhere('id', $ticket['id']));
    }
}

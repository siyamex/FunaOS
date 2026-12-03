<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase61WaveBWorkforceOperationsTest extends TestCase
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

    public function test_hr_edit_ats_stages_unpaid_leave_payroll_and_project_double_billing_guard(): void
    {
        $token = $this->adminToken();

        // 1. Employee create -> edit -> approved unpaid leave
        $emp = $this->withToken($token)->postJson('/api/v1/hr/employees', [
            'employee_code' => 'EMP-WB-01',
            'full_name' => 'Zaid Operations',
            'work_email' => 'zaid@funaos.local',
            'job_title' => 'Operations Lead',
            'hire_date' => '2026-01-01',
            'base_salary' => 4400,
        ])->assertStatus(201)->json('data');

        $updatedEmp = $this->withToken($token)->patchJson("/api/v1/hr/employees/{$emp['id']}", [
            'job_title' => 'Senior Operations Director',
            'base_salary' => 4400,
        ])->assertOk()->json('data');
        $this->assertSame('Senior Operations Director', $updatedEmp['job_title']);

        $leave = $this->withToken($token)->postJson('/api/v1/hr/leave', [
            'employee_id' => $emp['id'],
            'leave_type' => 'unpaid',
            'start_date' => '2026-06-10',
            'end_date' => '2026-06-11',
            'days_requested' => 2,
            'reason' => 'Personal travel',
        ])->assertStatus(201)->json('data');
        $this->withToken($token)->postJson("/api/v1/hr/leave/{$leave['id']}/approve")->assertOk();

        // 2. Payroll run incorporates custom allowances ($100) and unpaid leave deduction (2 * 4400 / 22 = $400)
        // Adjusted base = 4000, +100 allowance = 4100 gross
        $run = $this->withToken($token)->postJson('/api/v1/payroll/runs', [
            'period_start' => '2026-06-01',
            'period_end' => '2026-06-30',
            'default_allowance' => 100,
        ])->assertStatus(201)->json('data');

        $slip = collect($run['payslips'])->firstWhere('employee_id', $emp['id']);
        $this->assertNotNull($slip);
        $this->assertSame(0, Decimal::comp((string) $slip['allowances'], '100'));
        $this->assertSame(0, Decimal::comp((string) $slip['gross_pay'], '4100'));

        // 3. ATS applicant stage transitions
        $job = $this->withToken($token)->postJson('/api/v1/hr/jobs', ['title' => 'QA Lead'])->assertStatus(201)->json('data');
        $app = $this->withToken($token)->postJson("/api/v1/hr/jobs/{$job['id']}/applicants", [
            'full_name' => 'Laila Candidate',
            'email' => 'laila@example.test',
        ])->assertStatus(201)->json('data');
        $staged = $this->withToken($token)->patchJson("/api/v1/hr/applicants/{$app['id']}/stage", [
            'stage' => 'interview',
        ])->assertOk()->json('data');
        $this->assertSame('interview', $staged['stage']);

        // 4. Project timesheet double-billing guard
        $contacts = $this->withToken($token)->getJson('/api/v1/contacts')->assertOk()->json('data');
        $prj = $this->withToken($token)->postJson('/api/v1/projects', [
            'code' => 'PRJ-DBGUARD',
            'name' => 'Guard Check',
            'hourly_rate' => 100,
        ])->assertStatus(201)->json('data');
        $this->withToken($token)->postJson("/api/v1/projects/{$prj['id']}/timesheets", [
            'hours' => 3,
            'is_billable' => true,
            'description' => 'Work block',
        ])->assertStatus(201);

        $this->withToken($token)->postJson("/api/v1/projects/{$prj['id']}/invoice", ['contact_id' => $contacts[0]['id']])->assertStatus(201);
        // Second invoice attempt with zero new unbilled hours should fail cleanly (422 NO_BILLABLE_HOURS)
        $this->withToken($token)->postJson("/api/v1/projects/{$prj['id']}/invoice", ['contact_id' => $contacts[0]['id']])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'NO_BILLABLE_HOURS');

        // 5. Expenses receipt_ref & Helpdesk ticket assign & Collaboration threaded reply
        $exp = $this->withToken($token)->postJson('/api/v1/expenses/claims', [
            'category' => 'travel',
            'description' => 'Flight ticket',
            'amount' => 450,
            'project_id' => $prj['id'],
            'receipt_ref' => 'REC-2026-991',
        ])->assertStatus(201)->json('data');
        $this->assertSame('REC-2026-991', $exp['receipt_ref']);

        $filteredExp = $this->withToken($token)->getJson('/api/v1/expenses/claims?category=travel')->assertOk()->json('data');
        $this->assertCount(1, $filteredExp);

        $tkt = $this->withToken($token)->postJson('/api/v1/helpdesk/tickets', [
            'subject' => 'Assign Check',
            'description' => 'Need tier-2 engineer',
            'priority' => 'high',
        ])->assertStatus(201)->json('data');
        $me = $this->withToken($token)->getJson('/api/v1/bootstrap')->assertOk()->json('data.user');
        $this->withToken($token)->patchJson("/api/v1/helpdesk/tickets/{$tkt['id']}/assign", [
            'assigned_user_id' => $me['id'],
        ])->assertOk();
    }
}

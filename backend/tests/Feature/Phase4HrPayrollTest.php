<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase4HrPayrollTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    public function test_employee_onboarding_attendance_leave_and_deterministic_payroll_gl_posting(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        // 1. Onboard employee with 3200 base salary (20/hr -> 30/hr overtime @ 1.5x)
        $emp = $this->withToken($token)->postJson('/api/v1/hr/employees', [
            'employee_code' => 'EMP-001',
            'full_name' => 'Mariyam Ali',
            'work_email' => 'mariyam@funaos.local',
            'job_title' => 'Operations Lead',
            'hire_date' => '2026-11-01',
            'base_salary' => 3200,
        ])->assertStatus(201)->json('data');

        // 2. Record 10 hours overtime -> 10 * 20 * 1.5 = 300 overtime pay -> gross 3500
        $this->withToken($token)->postJson('/api/v1/hr/attendance', [
            'employee_id' => $emp['id'],
            'work_date' => '2026-11-15',
            'worked_hours' => 8,
            'overtime_hours' => 10,
        ])->assertStatus(201);

        // 3. Request & Approve 2 days annual leave -> balance drops from 20 to 18
        $leave = $this->withToken($token)->postJson('/api/v1/hr/leave', [
            'employee_id' => $emp['id'],
            'leave_type' => 'annual',
            'start_date' => '2026-11-20',
            'end_date' => '2026-11-21',
            'days_requested' => 2,
            'reason' => 'Family trip',
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/hr/leave/{$leave['id']}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $hr = $this->withToken($token)->getJson('/api/v1/hr/overview')->assertOk()->json('data');
        $this->assertSame(0, Decimal::comp((string) $hr['employees'][0]['annual_leave_balance_days'], '18'));

        // 4. Generate deterministic payroll run:
        // Gross = 3200 + 300 = 3500; Tax (10%) = 350; Pension (7%) = 245; Net = 2905
        $run = $this->withToken($token)->postJson('/api/v1/payroll/runs', [
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
        ])->assertStatus(201)->json('data');

        $this->assertSame(0, Decimal::comp($run['total_gross'], '3500'));
        $this->assertSame(0, Decimal::comp($run['total_deductions'], '595'));
        $this->assertSame(0, Decimal::comp($run['total_net'], '2905'));

        // 5. Approve & Post payroll to Accounting GL
        $posted = $this->withToken($token)->postJson("/api/v1/payroll/runs/{$run['id']}/post")
            ->assertOk()
            ->assertJsonPath('data.status', 'posted')
            ->json('data');

        $this->assertNotNull($posted['journal_entry_id']);

        $accounting = $this->withToken($token)->getJson('/api/v1/accounting/overview')->assertOk()->json('data');
        $this->assertTrue($accounting['statements']['trial_balance']['is_balanced']);
    }
}

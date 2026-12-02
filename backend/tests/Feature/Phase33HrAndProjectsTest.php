<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase33HrAndProjectsTest extends TestCase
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

    public function test_hr_leave_rejection_preserves_balance_and_exports_directory_csv(): void
    {
        $token = $this->adminToken();

        $emp = $this->withToken($token)->postJson('/api/v1/hr/employees', [
            'employee_code' => 'EMP-3301',
            'full_name' => '=Alice Engineer',
            'work_email' => 'alice.eng@funaos.local',
            'job_title' => 'Senior Systems Architect',
            'hire_date' => '2026-01-15',
            'base_salary' => 7200,
        ])->assertStatus(201)->json('data');

        $initialBalance = (string) $emp['annual_leave_balance_days'];

        $leave = $this->withToken($token)->postJson('/api/v1/hr/leave', [
            'employee_id' => $emp['id'],
            'leave_type' => 'annual',
            'start_date' => now()->addDays(5)->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
            'days_requested' => 3,
            'reason' => 'Family travel',
        ])->assertStatus(201)->json('data');

        // Reject leave request -> status rejected, balance untouched, duplicate action blocked
        $rejected = $this->withToken($token)
            ->postJson("/api/v1/hr/leave/{$leave['id']}/reject", ['reason' => 'Sprint release freeze'])
            ->assertOk()
            ->json('data');

        $this->assertSame('rejected', $rejected['status']);
        $this->assertSame('Sprint release freeze', $rejected['reason']);

        $this->withToken($token)
            ->postJson("/api/v1/hr/leave/{$leave['id']}/approve")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'INVALID_LEAVE_STATE');

        $overview = $this->withToken($token)->getJson('/api/v1/hr/overview')->assertOk()->json('data');
        $empFresh = collect($overview['employees'])->firstWhere('id', $emp['id']);
        $this->assertSame(0, Decimal::comp((string) $empFresh['annual_leave_balance_days'], $initialBalance));

        // Directory CSV export with formula neutralization
        $csvResp = $this->withToken($token)->get('/api/v1/hr/employees/export');
        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));
        $csv = $csvResp->streamedContent();
        $this->assertStringContainsString('EMP-3301', $csv);
        $this->assertStringContainsString("'=Alice Engineer", $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=hr.leave.rejected')->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }

    public function test_project_status_lifecycle_and_timesheets_csv_export(): void
    {
        $token = $this->adminToken();

        $project = $this->withToken($token)->postJson('/api/v1/projects', [
            'code' => 'PRJ-CSV-33',
            'name' => 'Cloud Migration',
            'budget_amount' => 10000,
            'hourly_rate' => 120,
        ])->assertStatus(201)->json('data');

        $task = $this->withToken($token)->postJson("/api/v1/projects/{$project['id']}/tasks", [
            'title' => 'Database cutover',
            'priority' => 'high',
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/projects/{$project['id']}/timesheets", [
            'task_id' => $task['id'],
            'hours' => 4.5,
            'is_billable' => true,
            'description' => '+Cutover rehearsal',
        ])->assertStatus(201);

        $this->withToken($token)->postJson("/api/v1/projects/{$project['id']}/timesheets", [
            'hours' => 2,
            'is_billable' => false,
            'description' => 'Internal sync',
        ])->assertStatus(201);

        $updated = $this->withToken($token)
            ->patchJson("/api/v1/projects/{$project['id']}/status", ['status' => 'completed'])
            ->assertOk()
            ->json('data');

        $this->assertSame('completed', $updated['status']);

        $csvResp = $this->withToken($token)->get("/api/v1/projects/{$project['id']}/timesheets/export");
        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));
        $csv = $csvResp->streamedContent();
        $this->assertStringContainsString('PRJ-CSV-33', $csv);
        $this->assertStringContainsString('Database cutover', $csv);
        $this->assertStringContainsString('540.00', $csv); // 4.5 * 120 = 540.00
        $this->assertStringContainsString("'+Cutover rehearsal", $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=projects.project.status_updated')->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }
}

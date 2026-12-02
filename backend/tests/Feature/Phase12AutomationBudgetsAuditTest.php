<?php

namespace Tests\Feature;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Shared\Decimal;
use App\Models\User;
use App\Modules\Invoicing\Models\Invoice;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase12AutomationBudgetsAuditTest extends TestCase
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

    public function test_accounting_budgets_compute_actuals_variance_and_utilization_with_bcmath(): void
    {
        $token = $this->adminToken();
        $overview = $this->withToken($token)->getJson('/api/v1/accounting/overview')->assertOk()->json('data');

        $expenseAcc = collect($overview['accounts'])->firstWhere('type', 'expense');
        $cashAcc = collect($overview['accounts'])->firstWhere('code', '1000') ?? $overview['accounts'][0];
        $journal = $overview['journals'][0];

        $this->withToken($token)->postJson('/api/v1/accounting/budgets', [
            'account_id' => $expenseAcc['id'],
            'name' => 'Annual Operating Budget',
            'budget_amount' => 1000,
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfYear()->toDateString(),
        ])->assertStatus(201);

        $this->withToken($token)->postJson('/api/v1/accounting/entries', [
            'journal_id' => $journal['id'],
            'entry_date' => now()->toDateString(),
            'reference' => 'BUD-ACT-1',
            'post_immediately' => true,
            'lines' => [
                ['account_id' => $expenseAcc['id'], 'description' => 'Cloud Infra', 'debit' => 350, 'credit' => 0],
                ['account_id' => $cashAcc['id'], 'description' => 'Cash Paid', 'debit' => 0, 'credit' => 350],
            ],
        ])->assertStatus(201);

        $updated = $this->withToken($token)->getJson('/api/v1/accounting/overview')->assertOk()->json('data');
        $budget = collect($updated['budgets'])->firstWhere('name', 'Annual Operating Budget');

        $this->assertNotNull($budget);
        $this->assertSame(0, Decimal::comp((string) $budget['actual_amount'], '350'));
        $this->assertSame(0, Decimal::comp((string) $budget['variance_amount'], '650'));
        $this->assertSame(0, Decimal::comp((string) $budget['utilization_percent'], '35'));
    }

    public function test_audit_csv_export_sanitizes_formulas_and_login_history_tracks_failures(): void
    {
        // Trigger a failed login so LoginHistory records it
        $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'WrongPassword!',
        ])->assertStatus(401);

        $token = $this->adminToken();
        $admin = User::query()->where('email', 'admin@funaos.local')->firstOrFail();

        // Inject formula-prefixed event via AuditLogService to verify CSV export sanitization
        app(AuditLogService::class)->record('=CMD|calc', 'security_probe', null, null, null, [], $admin->tenant_id, $admin->default_company_id, $admin);

        $csvResp = $this->withToken($token)->get('/api/v1/audit-logs/export');
        $csvResp->assertOk();
        $csv = $csvResp->streamedContent();
        $this->assertStringContainsString("'=CMD|calc", $csv);
        $this->assertStringNotContainsString("\n=CMD|calc", $csv);

        $logins = $this->withToken($token)->getJson('/api/v1/iam/login-history')->assertOk()->json('data');
        $this->assertGreaterThanOrEqual(1, $logins['suspicious_attempts_recent']);
        $this->assertNotEmpty($logins['entries']);
    }

    public function test_scheduled_operational_alerts_command_dispatches_and_deduplicates_notifications(): void
    {
        $token = $this->adminToken();
        $contacts = $this->withToken($token)->getJson('/api/v1/contacts')->assertOk()->json('data');

        $inv = $this->withToken($token)->postJson('/api/v1/invoicing/invoices', [
            'invoice_type' => 'customer_invoice',
            'contact_id' => $contacts[0]['id'],
            'issue_date' => now()->subDays(45)->toDateString(),
            'due_date' => now()->subDays(10)->toDateString(),
            'lines' => [
                ['description' => 'Overdue SLA Retainer', 'quantity' => 1, 'unit_price' => 500, 'tax_rate_percent' => 0],
            ],
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$inv['id']}/post")->assertOk();
        $this->assertDatabaseHas('invoices', ['id' => $inv['id'], 'status' => 'posted']);

        // Run operational alerts command
        $this->artisan('funaos:run-alerts')->assertSuccessful();

        $notifications = $this->withToken($token)->getJson('/api/v1/notifications')->assertOk()->json('data');
        $this->assertTrue(collect($notifications)->contains(fn ($n) => $n['type'] === 'finance_alert'));

        $countBeforeSecondRun = count($notifications);
        $this->artisan('funaos:run-alerts')->assertSuccessful();
        $notificationsAfter = $this->withToken($token)->getJson('/api/v1/notifications')->assertOk()->json('data');
        $this->assertCount($countBeforeSecondRun, $notificationsAfter);
    }
}

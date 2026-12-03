<?php

namespace Tests\Feature;

use App\Core\Notifications\Services\NotificationService;
use App\Models\User;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase50NotificationsAndFinalPolishTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    public function test_notifications_csv_export_sanitizes_formulas_and_records_audit_log(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->assertOk()->json('data.token');

        $admin = User::query()->where('email', 'admin@funaos.local')->firstOrFail();

        app(NotificationService::class)->send(
            recipient: $admin,
            title: '=SUM(A1) Overdue Alert',
            body: 'Invoice INV-50 needs attention',
            type: 'system_alert',
            severity: 'warning',
            actionUrl: '/invoicing',
            companyId: $admin->default_company_id,
        );

        $res = $this->withToken($token)->get('/api/v1/notifications/export');
        $res->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('content-type'));

        $csv = $res->streamedContent();
        $this->assertStringContainsString('Action URL', $csv);
        $this->assertStringContainsString("'=SUM(A1) Overdue Alert", $csv);
        $this->assertStringContainsString('/invoicing', $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=notifications.exported')
            ->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }
}

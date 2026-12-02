<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase37PosAndMarketingTest extends TestCase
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

    public function test_pos_shift_z_report_csv_export_includes_orders_and_variance(): void
    {
        $token = $this->adminToken();

        $prod = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'POS-Z-37',
            'name' => 'Barista Espresso',
            'product_type' => 'storable',
            'sale_price' => 50,
            'cost_price' => 15,
            'tax_rate_percent' => 0,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson('/api/v1/inventory/adjust', [
            'product_id' => $prod['id'],
            'quantity_delta' => 10,
        ])->assertStatus(201);

        $shift = $this->withToken($token)->postJson('/api/v1/pos/shifts/open', [
            'terminal_code' => 'POS-Z1',
            'opening_cash' => 100,
        ])->assertStatus(201)->json('data');

        $order = $this->withToken($token)->postJson('/api/v1/pos/checkout', [
            'client_tx_id' => 'zrep-tx-001',
            'pos_shift_id' => $shift['id'],
            'payment_method' => 'cash',
            'lines' => [['product_id' => $prod['id'], 'quantity' => 2]],
        ])->assertStatus(201)->json('data.order');

        // Expected cash = 100 + 100 = 200; close with 195 => variance -5.00
        $this->withToken($token)->postJson("/api/v1/pos/shifts/{$shift['id']}/close", [
            'closing_cash' => 195,
        ])->assertOk();

        $csvResp = $this->withToken($token)->get("/api/v1/pos/shifts/{$shift['id']}/export");
        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));
        $csv = $csvResp->streamedContent();
        $this->assertStringContainsString($order['receipt_number'], $csv);
        $this->assertStringContainsString('100.00', $csv);
        $this->assertStringContainsString('Z-REPORT', $csv);
        $this->assertStringContainsString('Variance: -5.00', $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=pos.shift.exported')->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }

    public function test_marketing_unsubscribe_audit_and_audience_csv_export(): void
    {
        $token = $this->adminToken();

        $list = $this->withToken($token)->postJson('/api/v1/marketing/lists', [
            'name' => 'VIP Buyers',
            'description' => 'Q4 Audience',
        ])->assertStatus(201)->json('data');

        $sub1 = $this->withToken($token)->postJson("/api/v1/marketing/lists/{$list['id']}/subscribers", [
            'email' => 'vip1@example.com',
            'full_name' => '=Formula Subscriber',
            'consented' => true,
        ])->assertStatus(201)->json('data');

        $sub2 = $this->withToken($token)->postJson("/api/v1/marketing/lists/{$list['id']}/subscribers", [
            'email' => 'vip2@example.com',
            'full_name' => 'Opt Out User',
            'consented' => true,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/marketing/subscribers/{$sub2['id']}/unsubscribe")->assertOk();

        $unsubAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=marketing.subscriber.unsubscribed')->assertOk()->json('data');
        $this->assertNotEmpty($unsubAudit['items'] ?? $unsubAudit);

        // Consented-only CSV omits vip2@example.com and neutralizes formula payload
        $csvResp = $this->withToken($token)->get("/api/v1/marketing/lists/{$list['id']}/export?consented_only=1");
        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));
        $csv = $csvResp->streamedContent();
        $this->assertStringContainsString('vip1@example.com', $csv);
        $this->assertStringContainsString("'=Formula Subscriber", $csv);
        $this->assertStringNotContainsString('vip2@example.com', $csv);

        $exportAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=marketing.list.exported')->assertOk()->json('data');
        $this->assertNotEmpty($exportAudit['items'] ?? $exportAudit);
    }
}

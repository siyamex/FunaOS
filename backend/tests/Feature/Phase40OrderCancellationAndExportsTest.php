<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase40OrderCancellationAndExportsTest extends TestCase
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

    public function test_sales_order_cancellation_releases_remaining_reservation_and_exports_csv(): void
    {
        $token = $this->adminToken();
        $customers = $this->withToken($token)->getJson('/api/v1/contacts?role=customer')->assertOk()->json('data');

        $prod = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'CANC-SO-40',
            'name' => 'Modem Pro',
            'product_type' => 'storable',
            'sale_price' => 150,
            'cost_price' => 70,
            'tax_rate_percent' => 0,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson('/api/v1/inventory/adjust', [
            'product_id' => $prod['id'],
            'quantity_delta' => 10,
        ])->assertStatus(201);

        $so1 = $this->withToken($token)->postJson('/api/v1/sales/orders', [
            'contact_id' => $customers[0]['id'],
            'lines' => [['product_id' => $prod['id'], 'quantity' => 6]],
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/sales/orders/{$so1['id']}/confirm")->assertOk();
        $lineId = $so1['lines'][0]['id'];

        // Partially deliver 2 of 6 -> on_hand=8, reserved=4
        $this->withToken($token)->postJson("/api/v1/sales/orders/{$so1['id']}/deliver", [
            'lines' => [['line_id' => $lineId, 'deliver_quantity' => 2]],
        ])->assertOk();

        // Cancel remaining backorder -> releases 4 reserved units cleanly
        $cancelled = $this->withToken($token)
            ->postJson("/api/v1/sales/orders/{$so1['id']}/cancel")
            ->assertOk()
            ->json('data');

        $this->assertSame('cancelled', $cancelled['status']);

        $inv = $this->withToken($token)->getJson('/api/v1/inventory/overview')->assertOk()->json('data');
        $quant = collect($inv['quants'])->firstWhere('product_id', $prod['id']);
        $this->assertSame(0, Decimal::comp((string) $quant['quantity_on_hand'], '8'));
        $this->assertSame(0, Decimal::comp((string) $quant['quantity_reserved'], '0'));

        // Re-cancelling blocked cleanly
        $this->withToken($token)->postJson("/api/v1/sales/orders/{$so1['id']}/cancel")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'INVALID_ORDER_STATE');

        // Remaining 8 units are fully available for a new order
        $so2 = $this->withToken($token)->postJson('/api/v1/sales/orders', [
            'contact_id' => $customers[0]['id'],
            'lines' => [['product_id' => $prod['id'], 'quantity' => 8]],
        ])->assertStatus(201)->json('data');
        $this->withToken($token)->postJson("/api/v1/sales/orders/{$so2['id']}/confirm")->assertOk();

        $csvResp = $this->withToken($token)->get('/api/v1/sales/orders/export');
        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));
        $csv = $csvResp->streamedContent();
        $this->assertStringContainsString($so1['order_number'], $csv);
        $this->assertStringContainsString('cancelled', $csv);
        $this->assertStringContainsString($so2['order_number'], $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=sales.orders.exported')->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }

    public function test_purchase_order_cancellation_guards_received_pos_and_exports_csv(): void
    {
        $token = $this->adminToken();
        $suppliers = $this->withToken($token)->getJson('/api/v1/contacts?role=supplier')->assertOk()->json('data');

        $prod = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'CANC-PO-40',
            'name' => 'Copper Spool',
            'product_type' => 'storable',
            'sale_price' => 90,
            'cost_price' => 45,
            'tax_rate_percent' => 0,
        ])->assertStatus(201)->json('data');

        $po1 = $this->withToken($token)->postJson('/api/v1/purchase/orders', [
            'supplier_id' => $suppliers[0]['id'],
            'lines' => [['product_id' => $prod['id'], 'quantity' => 5]],
        ])->assertStatus(201)->json('data');
        $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po1['id']}/approve")->assertOk();

        $cancelled = $this->withToken($token)
            ->postJson("/api/v1/purchase/orders/{$po1['id']}/cancel")
            ->assertOk()
            ->json('data');
        $this->assertSame('cancelled', $cancelled['status']);

        $po2 = $this->withToken($token)->postJson('/api/v1/purchase/orders', [
            'supplier_id' => $suppliers[0]['id'],
            'lines' => [['product_id' => $prod['id'], 'quantity' => 4]],
        ])->assertStatus(201)->json('data');
        $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po2['id']}/approve")->assertOk();
        $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po2['id']}/receive")->assertOk();

        // Received PO cannot be cancelled
        $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po2['id']}/cancel")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'INVALID_PO_STATE');

        $csvResp = $this->withToken($token)->get('/api/v1/purchase/orders/export');
        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));
        $csv = $csvResp->streamedContent();
        $this->assertStringContainsString($po1['po_number'], $csv);
        $this->assertStringContainsString('cancelled', $csv);
        $this->assertStringContainsString($po2['po_number'], $csv);
        $this->assertStringContainsString('received', $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=purchase.orders.exported')->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }
}

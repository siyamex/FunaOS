<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase30PartialFulfillmentTest extends TestCase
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

    public function test_partial_purchase_receipts_and_three_way_match_completion(): void
    {
        $token = $this->adminToken();
        $suppliers = $this->withToken($token)->getJson('/api/v1/contacts?role=supplier')->assertOk()->json('data');

        $prod = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'PART-PO-10',
            'name' => 'Rack Chassis',
            'product_type' => 'storable',
            'sale_price' => 300,
            'cost_price' => 150,
            'tax_rate_percent' => 0,
        ])->assertStatus(201)->json('data');

        $po = $this->withToken($token)->postJson('/api/v1/purchase/orders', [
            'supplier_id' => $suppliers[0]['id'],
            'lines' => [['product_id' => $prod['id'], 'quantity' => 10]],
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po['id']}/approve")->assertOk();
        $lineId = $po['lines'][0]['id'];

        // 1. Partial receipt of 4 units -> status partially_received, stock = 4
        $r1 = $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po['id']}/receive", [
            'lines' => [['line_id' => $lineId, 'receive_quantity' => 4]],
        ])->assertOk()->json('data');

        $this->assertSame('partially_received', $r1['status']);
        $this->assertSame(0, Decimal::comp((string) $r1['lines'][0]['received_quantity'], '4'));

        // Billing blocked until full receipt
        $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po['id']}/bill")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'THREE_WAY_MATCH_FAILED');

        // Over-receipt of 7 (> 6 remaining) rejected cleanly
        $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po['id']}/receive", [
            'lines' => [['line_id' => $lineId, 'receive_quantity' => 7]],
        ])->assertStatus(422)->assertJsonPath('error.code', 'OVER_RECEIPT_QUANTITY');

        // 2. Final receipt of 6 units -> status received, stock = 10, then 3-Way Match succeeds
        $r2 = $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po['id']}/receive", [
            'lines' => [['line_id' => $lineId, 'receive_quantity' => 6]],
        ])->assertOk()->json('data');

        $this->assertSame('received', $r2['status']);
        $this->assertSame(0, Decimal::comp((string) $r2['lines'][0]['received_quantity'], '10'));

        $bill = $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po['id']}/bill")->assertStatus(201)->json('data');
        $this->assertSame('supplier_bill', $bill['invoice_type']);
    }

    public function test_partial_sales_deliveries_and_backorder_completion(): void
    {
        $token = $this->adminToken();
        $customers = $this->withToken($token)->getJson('/api/v1/contacts?role=customer')->assertOk()->json('data');

        $prod = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'PART-SO-10',
            'name' => 'Edge Terminal',
            'product_type' => 'storable',
            'sale_price' => 250,
            'cost_price' => 100,
            'tax_rate_percent' => 0,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson('/api/v1/inventory/adjust', [
            'product_id' => $prod['id'],
            'quantity_delta' => 10,
        ])->assertStatus(201);

        $so = $this->withToken($token)->postJson('/api/v1/sales/orders', [
            'contact_id' => $customers[0]['id'],
            'lines' => [['product_id' => $prod['id'], 'quantity' => 10]],
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/sales/orders/{$so['id']}/confirm")->assertOk();
        $lineId = $so['lines'][0]['id'];

        // 1. Partial delivery of 3 units -> partially_delivered, stock drops 10 -> 7
        $d1 = $this->withToken($token)->postJson("/api/v1/sales/orders/{$so['id']}/deliver", [
            'lines' => [['line_id' => $lineId, 'deliver_quantity' => 3]],
        ])->assertOk()->json('data');

        $this->assertSame('partially_delivered', $d1['status']);
        $this->assertSame(0, Decimal::comp((string) $d1['lines'][0]['delivered_quantity'], '3'));

        $invMid = $this->withToken($token)->getJson('/api/v1/inventory/overview')->assertOk()->json('data');
        $quantMid = collect($invMid['quants'])->firstWhere('product_id', $prod['id']);
        $this->assertSame(0, Decimal::comp((string) $quantMid['quantity_on_hand'], '7'));

        // Over-delivery of 8 (> 7 remaining) rejected cleanly
        $this->withToken($token)->postJson("/api/v1/sales/orders/{$so['id']}/deliver", [
            'lines' => [['line_id' => $lineId, 'deliver_quantity' => 8]],
        ])->assertStatus(422)->assertJsonPath('error.code', 'OVER_DELIVERY_QUANTITY');

        // 2. Final backorder delivery of remaining 7 units -> delivered, stock drops 7 -> 0
        $d2 = $this->withToken($token)->postJson("/api/v1/sales/orders/{$so['id']}/deliver", [
            'lines' => [['line_id' => $lineId, 'deliver_quantity' => 7]],
        ])->assertOk()->json('data');

        $this->assertSame('delivered', $d2['status']);
        $this->assertSame(0, Decimal::comp((string) $d2['lines'][0]['delivered_quantity'], '10'));

        $invEnd = $this->withToken($token)->getJson('/api/v1/inventory/overview')->assertOk()->json('data');
        $quantEnd = collect($invEnd['quants'])->firstWhere('product_id', $prod['id']);
        $this->assertSame(0, Decimal::comp((string) $quantEnd['quantity_on_hand'], '0'));
    }
}

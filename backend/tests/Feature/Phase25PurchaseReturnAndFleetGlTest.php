<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase25PurchaseReturnAndFleetGlTest extends TestCase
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

    public function test_purchase_return_to_vendor_deducts_stock_and_posts_debit_note(): void
    {
        $token = $this->adminToken();
        $suppliers = $this->withToken($token)->getJson('/api/v1/contacts?role=supplier')->assertOk()->json('data');

        $prod = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'RTV-SSD-1TB',
            'name' => 'NVMe Enterprise SSD',
            'product_type' => 'storable',
            'sale_price' => 160,
            'cost_price' => 90,
            'tax_rate_percent' => 0,
        ])->assertStatus(201)->json('data');

        // Purchase 5 units @ $90 = $450, approve -> receive (+5 stock) -> bill -> post bill
        $po = $this->withToken($token)->postJson('/api/v1/purchase/orders', [
            'supplier_id' => $suppliers[0]['id'],
            'lines' => [['product_id' => $prod['id'], 'quantity' => 5]],
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po['id']}/approve")->assertOk();
        $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po['id']}/receive")->assertOk();
        $bill = $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po['id']}/bill")->assertStatus(201)->json('data');
        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$bill['id']}/post")->assertOk();

        // Confirm stock is 5 before return
        $invMid = $this->withToken($token)->getJson('/api/v1/inventory/overview')->assertOk()->json('data');
        $quantMid = collect($invMid['quants'])->firstWhere('product_id', $prod['id']);
        $this->assertSame(0, Decimal::comp((string) $quantMid['quantity_on_hand'], '5'));

        // Return to vendor -> deducts 5 stock and posts supplier_debit_note ($450)
        $rtv = $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po['id']}/return", [
            'issue_debit_note' => true,
            'notes' => 'Returned defective batch',
        ])->assertOk()->json('data');

        $this->assertSame('cancelled', $rtv['order']['status']);
        $this->assertNotNull($rtv['debit_note']);
        $this->assertSame('supplier_debit_note', $rtv['debit_note']['invoice_type']);
        $this->assertSame('posted', $rtv['debit_note']['status']);
        $this->assertSame(0, Decimal::comp((string) $rtv['debit_note']['grand_total'], '450'));

        // Stock returned back to 0
        $invAfter = $this->withToken($token)->getJson('/api/v1/inventory/overview')->assertOk()->json('data');
        $quantAfter = collect($invAfter['quants'])->firstWhere('product_id', $prod['id']);
        $this->assertSame(0, Decimal::comp((string) $quantAfter['quantity_on_hand'], '0'));
    }

    public function test_fleet_maintenance_expense_posts_balanced_journal_and_sums_vehicle_cost(): void
    {
        $token = $this->adminToken();

        $vehicle = $this->withToken($token)->postJson('/api/v1/fleet/vehicles', [
            'plate_number' => 'TRK-8840',
            'model_name' => 'Isuzu Cargo Truck',
            'odometer_km' => 42000,
        ])->assertStatus(201)->json('data');

        $log = $this->withToken($token)->postJson("/api/v1/fleet/vehicles/{$vehicle['id']}/maintenance", [
            'service_type' => 'Brake Overhaul',
            'cost' => 350,
            'odometer_km' => 42350,
            'post_to_ledger' => true,
        ])->assertStatus(201)->json('data');

        $this->assertNotNull($log['journal_entry'] ?? null);
        $this->assertSame('posted', $log['journal_entry']['status']);

        $vehicles = $this->withToken($token)->getJson('/api/v1/fleet/vehicles')->assertOk()->json('data');
        $updated = collect($vehicles)->firstWhere('id', $vehicle['id']);
        $this->assertSame('350.00', $updated['total_maintenance_cost']);
        $this->assertSame(42350, $updated['odometer_km']);

        // Confirm balanced General Ledger reflects Dr Operating Expense 6000 = $350
        $acc = $this->withToken($token)->getJson('/api/v1/accounting/overview')->assertOk()->json('data');
        $this->assertTrue($acc['statements']['trial_balance']['is_balanced']);
        $expRow = collect($acc['statements']['trial_balance']['rows'])->firstWhere('code', '6000');
        $this->assertNotNull($expRow);
        $this->assertSame(0, Decimal::comp((string) $expRow['debit'], '350'));
    }
}

<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase20BankAutoMatchAndCycleCountTest extends TestCase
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

    public function test_bank_csv_import_and_auto_match_reconciliation(): void
    {
        $token = $this->adminToken();
        $contacts = $this->withToken($token)->getJson('/api/v1/contacts')->assertOk()->json('data');

        // 1. Customer Invoice ($425) + inbound payment
        $custInv = $this->withToken($token)->postJson('/api/v1/invoicing/invoices', [
            'invoice_type' => 'customer_invoice',
            'contact_id' => $contacts[0]['id'],
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(15)->toDateString(),
            'lines' => [['description' => 'Cloud Subscription', 'quantity' => 1, 'unit_price' => 425, 'tax_rate_percent' => 0]],
        ])->assertStatus(201)->json('data');
        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$custInv['id']}/post")->assertOk();
        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$custInv['id']}/payments", [
            'amount' => 425,
            'payment_date' => now()->toDateString(),
            'method' => 'bank_transfer',
            'reference' => 'WIRE-REF-425',
        ])->assertStatus(201);

        // 2. Supplier Bill ($120) + outbound payment
        $suppBill = $this->withToken($token)->postJson('/api/v1/invoicing/invoices', [
            'invoice_type' => 'supplier_bill',
            'contact_id' => $contacts[0]['id'],
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(15)->toDateString(),
            'lines' => [['description' => 'Hosting Expense', 'quantity' => 1, 'unit_price' => 120, 'tax_rate_percent' => 0]],
        ])->assertStatus(201)->json('data');
        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$suppBill['id']}/post")->assertOk();
        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$suppBill['id']}/payments", [
            'amount' => 120,
            'payment_date' => now()->toDateString(),
            'method' => 'bank_transfer',
            'reference' => 'ACH-OUT-120',
        ])->assertStatus(201);

        // 3. Bulk CSV import with 2 matching rows and 1 unmatched fee row
        $today = now()->toDateString();
        $csv = implode("\n", [
            'date,description,reference,amount',
            "{$today},Customer Wire Receipt,WIRE-REF-425,425.00",
            "{$today},Hosting Provider ACH,ACH-OUT-120,-120.00",
            "{$today},Monthly Bank Fee,FEE-001,-15.00",
        ]);

        $import = $this->withToken($token)->postJson('/api/v1/accounting/bank-statements/import', [
            'csv' => $csv,
            'auto_match' => true,
        ])->assertStatus(201)->json('data');

        $this->assertSame(3, $import['imported_count']);
        $this->assertSame(2, $import['matched_count']);
        $this->assertSame(1, $import['unmatched_count']);

        // 4. Register late payment of $15 matching the leftover bank fee & trigger explicit auto-match
        $feeBill = $this->withToken($token)->postJson('/api/v1/invoicing/invoices', [
            'invoice_type' => 'supplier_bill',
            'contact_id' => $contacts[0]['id'],
            'issue_date' => $today,
            'due_date' => $today,
            'lines' => [['description' => 'Monthly Bank Fee', 'quantity' => 1, 'unit_price' => 15, 'tax_rate_percent' => 0]],
        ])->assertStatus(201)->json('data');
        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$feeBill['id']}/post")->assertOk();
        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$feeBill['id']}/payments", [
            'amount' => 15,
            'payment_date' => $today,
            'method' => 'bank_transfer',
            'reference' => 'FEE-001',
        ])->assertStatus(201);

        $rematch = $this->withToken($token)->postJson('/api/v1/accounting/bank-statements/auto-match')
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $rematch['matched_count']);
        $this->assertSame(0, $rematch['remaining_unreconciled_count']);
    }

    public function test_physical_cycle_count_and_automated_reorder_purchase_order(): void
    {
        $token = $this->adminToken();
        $contacts = $this->withToken($token)->getJson('/api/v1/contacts')->assertOk()->json('data');

        $prod = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'CC-ITEM-01',
            'name' => 'Network Switch 24P',
            'product_type' => 'storable',
            'sale_price' => 40,
            'cost_price' => 20,
            'tax_rate_percent' => 0,
            'reorder_min_qty' => 10,
            'reorder_target_qty' => 25,
        ])->assertStatus(201)->json('data');

        // Seed 12 units on hand
        $this->withToken($token)->postJson('/api/v1/inventory/adjust', [
            'product_id' => $prod['id'],
            'quantity_delta' => 12,
        ])->assertStatus(201);

        // Apply physical cycle count finding only 4 units -> delta -8
        $cc = $this->withToken($token)->postJson('/api/v1/inventory/cycle-count', [
            'notes' => 'Q4 Warehouse Bin Verification',
            'counts' => [
                ['product_id' => $prod['id'], 'counted_qty' => 4],
            ],
        ])->assertStatus(201)->json('data');

        $this->assertSame(1, $cc['counted_items']);
        $this->assertSame(1, $cc['adjusted_items']);
        $this->assertSame(0, Decimal::comp((string) $cc['variances'][0]['delta'], '-8'));

        // Reorder proposals should now propose 25 - 4 = 21 units
        $inv = $this->withToken($token)->getJson('/api/v1/inventory/overview')->assertOk()->json('data');
        $proposal = collect($inv['reorder_proposals'])->firstWhere('product_id', $prod['id']);
        $this->assertNotNull($proposal);
        $this->assertSame(0, Decimal::comp((string) $proposal['suggested_order_qty'], '21'));

        // Generate automated replenishment PO for the flagged product
        $po = $this->withToken($token)->postJson('/api/v1/purchase/orders/from-reorder', [
            'supplier_id' => $contacts[0]['id'],
            'product_ids' => [$prod['id']],
        ])->assertStatus(201)->json('data');

        $this->assertSame('request', $po['status']);
        $this->assertCount(1, $po['lines']);
        $this->assertSame(0, Decimal::comp((string) $po['lines'][0]['quantity'], '21'));
        $this->assertSame(0, Decimal::comp((string) $po['subtotal'], '420'));
    }
}

<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase60WaveACoreFinanceSupplyTest extends TestCase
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

    public function test_contact_payment_terms_products_update_and_lot_reservation_flow(): void
    {
        $token = $this->adminToken();

        // 1. Contact with custom payment terms & secondary addresses
        $contact = $this->withToken($token)->postJson('/api/v1/contacts', [
            'type' => 'company',
            'is_customer' => true,
            'is_supplier' => true,
            'name' => 'Wave A Global Buyer',
            'email' => 'wavea@buyer.test',
            'payment_terms_days' => 15,
            'addresses' => [['label' => 'Warehouse Dock', 'address_line1' => '88 Harbor Way', 'city' => 'Austin']],
        ])->assertStatus(201)->json('data');

        $this->assertCount(1, $contact['addresses']);

        // 2. Product with serial tracking + PATCH update + active valid_from/valid_to price list
        $prod = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'LOT-SKU-01',
            'name' => 'Precision Sensor',
            'product_type' => 'storable',
            'sale_price' => 150,
            'cost_price' => 80,
            'tax_rate_percent' => 0,
            'track_serial_lot' => true,
        ])->assertStatus(201)->json('data');

        $this->assertTrue($prod['track_serial_lot']);

        $updatedProd = $this->withToken($token)->patchJson("/api/v1/products/{$prod['id']}", [
            'sale_price' => 160,
        ])->assertOk()->json('data');
        $this->assertSame(0, Decimal::comp((string) $updatedProd['sale_price'], '160'));

        // Expired price list should be ignored, active window should resolve
        $this->withToken($token)->postJson('/api/v1/products/price-lists', [
            'name' => 'Old Expired List',
            'contact_id' => $contact['id'],
            'valid_from' => now()->subMonths(3)->toDateString(),
            'valid_to' => now()->subMonth()->toDateString(),
            'items' => [['product_id' => $prod['id'], 'min_quantity' => 1, 'unit_price' => 99]],
        ])->assertStatus(201);

        $this->withToken($token)->postJson('/api/v1/products/price-lists', [
            'name' => 'Active VIP Q4',
            'contact_id' => $contact['id'],
            'valid_from' => now()->subDay()->toDateString(),
            'valid_to' => now()->addMonth()->toDateString(),
            'items' => [['product_id' => $prod['id'], 'min_quantity' => 1, 'unit_price' => 140]],
        ])->assertStatus(201);

        $resolved = $this->withToken($token)->getJson("/api/v1/products/resolve-price?product_id={$prod['id']}&contact_id={$contact['id']}&quantity=1")
            ->assertOk()->json('data');
        $this->assertSame(0, Decimal::comp((string) $resolved['unit_price'], '140'));

        // 3. Adjust lot-tracked inventory with expiry_date, verify valuation & Sales Order reserve/deliver!
        $beforeVal = (string) $this->withToken($token)->getJson('/api/v1/inventory/overview')->assertOk()->json('data.valuation.total_value');
        $this->withToken($token)->postJson('/api/v1/inventory/adjust', [
            'product_id' => $prod['id'],
            'quantity_delta' => 10,
            'lot_serial' => 'BATCH-2026-A',
            'expiry_date' => now()->addDays(10)->toDateString(),
        ])->assertStatus(201);

        $invOverview = $this->withToken($token)->getJson('/api/v1/inventory/overview')->assertOk()->json('data');
        $this->assertGreaterThanOrEqual(1, $invOverview['valuation']['expiring_soon_count']);
        $this->assertSame(0, Decimal::comp(Decimal::sub((string) $invOverview['valuation']['total_value'], $beforeVal), '800'));

        $so = $this->withToken($token)->postJson('/api/v1/sales/orders', [
            'contact_id' => $contact['id'],
            'lines' => [['product_id' => $prod['id'], 'quantity' => 4]],
        ])->assertStatus(201)->json('data');

        // Confirm reserves lot-tracked stock cleanly instead of failing on lot_serial = ''
        $this->withToken($token)->postJson("/api/v1/sales/orders/{$so['id']}/confirm")->assertOk();
        $this->withToken($token)->postJson("/api/v1/sales/orders/{$so['id']}/deliver")->assertOk();
        $inv = $this->withToken($token)->postJson("/api/v1/sales/orders/{$so['id']}/invoice")->assertStatus(201)->json('data');

        // Payment terms (15 days) respected automatically on invoice due_date
        $this->assertSame(now()->addDays(15)->toDateString(), substr((string) $inv['due_date'], 0, 10));

        // Posting invoice + credit note reconciles source invoice amount_due to 0
        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$inv['id']}/post")->assertOk();
        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$inv['id']}/credit-note", ['post_immediately' => true])
            ->assertStatus(201);

        $reconciledInv = collect($this->withToken($token)->getJson('/api/v1/invoicing/invoices')->assertOk()->json('data'))
            ->firstWhere('id', $inv['id']);
        $this->assertSame('paid', $reconciledInv['status']);
        $this->assertSame(0, Decimal::comp((string) $reconciledInv['amount_due'], '0'));
    }

    public function test_purchase_partial_billing_asset_disposal_and_recurring_journals(): void
    {
        $token = $this->adminToken();
        $supplier = $this->withToken($token)->postJson('/api/v1/contacts', [
            'type' => 'company',
            'is_supplier' => true,
            'name' => 'Partial Supply Vendor',
            'payment_terms_days' => 20,
        ])->assertStatus(201)->json('data');

        $prod = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'PART-ITEM-1',
            'name' => 'Modular Frame',
            'product_type' => 'storable',
            'sale_price' => 200,
            'cost_price' => 100,
            'tax_rate_percent' => 0,
        ])->assertStatus(201)->json('data');

        $po = $this->withToken($token)->postJson('/api/v1/purchase/orders', [
            'supplier_id' => $supplier['id'],
            'lines' => [['product_id' => $prod['id'], 'quantity' => 5]],
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po['id']}/approve")->assertOk();
        $lineId = $po['lines'][0]['id'];
        $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po['id']}/receive", [
            'lines' => [['line_id' => $lineId, 'receive_quantity' => 2]],
        ])->assertOk();

        // Default strict 3-way match still blocks partial PO
        $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po['id']}/bill")->assertStatus(422);

        // Explicit partial bill invoices only received 2 units ($200)
        $partialBill = $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po['id']}/bill", [
            'allow_partial_bill' => true,
        ])->assertStatus(201)->json('data');
        $this->assertSame(0, Decimal::comp((string) $partialBill['grand_total'], '200'));

        // Fixed asset disposal & recurring journal execution
        $asset = $this->withToken($token)->postJson('/api/v1/accounting/assets', [
            'asset_code' => 'FA-WAVEA-1',
            'name' => 'CNC Milling Unit',
            'acquisition_date' => '2026-01-01',
            'acquisition_cost' => 12000,
            'salvage_value' => 0,
            'useful_life_months' => 60,
        ])->assertStatus(201)->json('data');

        $disposed = $this->withToken($token)->postJson("/api/v1/accounting/assets/{$asset['id']}/dispose", [
            'disposal_amount' => 10000,
        ])->assertOk()->json('data');
        $this->assertSame('disposed', $disposed['status']);

        $acc = $this->withToken($token)->getJson('/api/v1/accounting/overview')->assertOk()->json('data');
        $genJournal = collect($acc['journals'])->firstWhere('code', 'GEN');
        $expAcc = collect($acc['accounts'])->firstWhere('code', '6000');
        $bankAcc = collect($acc['accounts'])->firstWhere('code', '1010');

        $rj = $this->withToken($token)->postJson('/api/v1/accounting/recurring', [
            'journal_id' => $genJournal['id'],
            'name' => 'Monthly Office Lease',
            'frequency' => 'monthly',
            'next_run_date' => '2026-06-01',
            'lines' => [
                ['account_id' => $expAcc['id'], 'description' => 'Lease expense', 'debit' => 2500, 'credit' => 0],
                ['account_id' => $bankAcc['id'], 'description' => 'Lease bank payment', 'debit' => 0, 'credit' => 2500],
            ],
        ])->assertStatus(201)->json('data');

        $runRes = $this->withToken($token)->postJson("/api/v1/accounting/recurring/{$rj['id']}/run")
            ->assertOk()->json('data');
        $this->assertSame('posted', $runRes['journal_entry']['status']);
        $this->assertSame('2026-07-01', substr((string) $runRes['recurring_journal']['next_run_date'], 0, 10));
    }
}

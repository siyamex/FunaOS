<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase32LedgerExportAndTraceabilityTest extends TestCase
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

    public function test_inventory_moves_csv_export_and_lot_serial_traceability(): void
    {
        $token = $this->adminToken();

        $product = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'LOT-MED-01',
            'name' => 'Sterile Sensor Kit',
            'product_type' => 'storable',
            'sale_price' => 120,
            'cost_price' => 40,
            'tax_rate_percent' => 0,
        ])->assertStatus(201)->json('data');

        $overview = $this->withToken($token)->getJson('/api/v1/inventory/overview')->assertOk()->json('data');
        $mainWh = $overview['warehouses'][0];

        $eastWh = $this->withToken($token)->postJson('/api/v1/inventory/warehouses', [
            'code' => 'WH-EAST',
            'name' => 'East Hub Warehouse',
        ])->assertStatus(201)->json('data');

        // Receive 12 units under LOT-BATCH-99 with formula-injection payload in notes
        $this->withToken($token)->postJson('/api/v1/inventory/adjust', [
            'product_id' => $product['id'],
            'warehouse_id' => $mainWh['id'],
            'quantity_delta' => 12,
            'lot_serial' => 'LOT-BATCH-99',
            'notes' => '=SUM(A1:A2) initial receipt',
        ])->assertStatus(201);

        // Transfer 4 units to WH-EAST under the same lot
        $this->withToken($token)->postJson('/api/v1/inventory/transfer', [
            'product_id' => $product['id'],
            'from_warehouse_id' => $mainWh['id'],
            'to_warehouse_id' => $eastWh['id'],
            'quantity' => 4,
            'lot_serial' => 'LOT-BATCH-99',
            'notes' => 'Regional distribution',
        ])->assertStatus(201);

        $csvResp = $this->withToken($token)->get('/api/v1/inventory/moves/export?lot_serial=LOT-BATCH-99');
        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));
        $csv = $csvResp->streamedContent();
        $this->assertStringContainsString('Product SKU', $csv);
        $this->assertStringContainsString('LOT-MED-01', $csv);
        $this->assertStringContainsString('LOT-BATCH-99', $csv);
        $this->assertStringContainsString("'=SUM(A1:A2) initial receipt", $csv);

        $trace = $this->withToken($token)
            ->getJson('/api/v1/inventory/trace?lot_serial=LOT-BATCH-99')
            ->assertOk()
            ->json('data');

        $this->assertSame('LOT-BATCH-99', $trace['lot_serial']);
        $this->assertSame('12.00', $trace['total_on_hand']);
        $this->assertCount(2, $trace['quants']);
        $this->assertCount(3, $trace['moves']);
        $this->assertSame(0, Decimal::comp((string) collect($trace['quants'])->firstWhere('warehouse_id', $eastWh['id'])['quantity_on_hand'], '4'));

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=inventory.moves.exported')->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }

    public function test_accounting_trial_balance_csv_export_streams_balanced_rows(): void
    {
        $token = $this->adminToken();

        $overview = $this->withToken($token)->getJson('/api/v1/accounting/overview')->assertOk()->json('data');
        $bankAcc = collect($overview['accounts'])->firstWhere('code', '1010');
        $revAcc = collect($overview['accounts'])->firstWhere('code', '4000');
        $journal = collect($overview['journals'])->firstWhere('code', 'GEN') ?? $overview['journals'][0];

        $this->withToken($token)->postJson('/api/v1/accounting/entries', [
            'journal_id' => $journal['id'],
            'entry_date' => now()->toDateString(),
            'reference' => 'TB-CSV-CHECK',
            'post_immediately' => true,
            'lines' => [
                ['account_id' => $bankAcc['id'], 'description' => 'Cash deposit', 'debit' => 1500, 'credit' => 0],
                ['account_id' => $revAcc['id'], 'description' => 'Consulting income', 'debit' => 0, 'credit' => 1500],
            ],
        ])->assertStatus(201);

        $csvResp = $this->withToken($token)->get('/api/v1/accounting/trial-balance/export');
        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));
        $csv = $csvResp->streamedContent();
        $this->assertStringContainsString('Account Code', $csv);
        $this->assertStringContainsString('1010', $csv);
        $this->assertStringContainsString('4000', $csv);
        $this->assertStringContainsString('TOTAL', $csv);
        $this->assertStringContainsString('balanced', $csv);
        $this->assertStringContainsString('1500.00', $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=accounting.trial_balance.exported')->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }
}

<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase27ProductsExportAndAssetTrackingTest extends TestCase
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

    public function test_products_catalog_csv_export_with_margin_and_barcode_lookup(): void
    {
        $token = $this->adminToken();

        // Sale 200, Cost 120 -> Margin = (80 / 200) * 100 = 40.00%
        $prod = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'BAR-POS-99',
            'barcode' => '8901234567890',
            'name' => '=FormulaProduct Thermal Printer',
            'product_type' => 'storable',
            'sale_price' => 200,
            'cost_price' => 120,
            'tax_rate_percent' => 10,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson('/api/v1/inventory/adjust', [
            'product_id' => $prod['id'],
            'quantity_delta' => 15,
        ])->assertStatus(201);

        // Barcode lookup resolves product + stock on hand
        $lookup = $this->withToken($token)->getJson('/api/v1/products/lookup?code=8901234567890')
            ->assertOk()
            ->json('data');

        $this->assertSame('BAR-POS-99', $lookup['product']['sku']);
        $this->assertSame('15.00', $lookup['stock']['on_hand']);

        // Missing code returns 404 PRODUCT_NOT_FOUND
        $this->withToken($token)->getJson('/api/v1/products/lookup?code=UNKNOWN-CODE')
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'PRODUCT_NOT_FOUND');

        // CSV Export computes margin_percent=40.00 and neutralizes '=' prefix
        $export = $this->withToken($token)->get('/api/v1/products/export')->assertOk();
        $csv = $export->streamedContent();
        $this->assertStringContainsString('sku,barcode,name,category,product_type,uom,sale_price,cost_price,margin_percent', $csv);
        $this->assertStringContainsString("'=FormulaProduct Thermal Printer", $csv);
        $this->assertStringContainsString('40.00', $csv);
    }

    public function test_enterprise_asset_relocation_and_maintenance_schedule_update(): void
    {
        $token = $this->adminToken();

        $asset = $this->withToken($token)->postJson('/api/v1/assets', [
            'asset_tag' => 'AST-UPS-01',
            'name' => 'Data Center UPS 30kVA',
            'category' => 'facility',
            'location' => 'HQ Basement Vault',
        ])->assertStatus(201)->json('data');

        $updated = $this->withToken($token)->patchJson("/api/v1/assets/{$asset['id']}/status", [
            'condition_status' => 'maintenance',
            'location' => 'Branch Annex Rack 2',
            'next_maintenance_date' => '2027-03-15',
        ])->assertOk()->json('data');

        $this->assertSame('maintenance', $updated['condition_status']);
        $this->assertSame('Branch Annex Rack 2', $updated['location']);
        $this->assertStringStartsWith('2027-03-15', $updated['next_maintenance_date']);
    }
}

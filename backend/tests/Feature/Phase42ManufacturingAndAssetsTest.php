<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase42ManufacturingAndAssetsTest extends TestCase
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

    public function test_manufacturing_order_cancellation_guards_done_and_exports_csv_with_audit(): void
    {
        $token = $this->adminToken();

        $raw = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'RAW-42',
            'name' => 'Steel Frame',
            'product_type' => 'storable',
            'sale_price' => 50,
            'cost_price' => 20,
            'tax_rate_percent' => 0,
        ])->assertStatus(201)->json('data');

        $fg = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'FG-42',
            'name' => '=HYPERLINK("http://bad") Assembly',
            'product_type' => 'storable',
            'sale_price' => 200,
            'cost_price' => 90,
            'tax_rate_percent' => 0,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson('/api/v1/inventory/adjust', [
            'product_id' => $raw['id'],
            'quantity_delta' => 10,
        ])->assertStatus(201);

        $bom = $this->withToken($token)->postJson('/api/v1/manufacturing/boms', [
            'code' => 'BOM-42',
            'product_id' => $fg['id'],
            'quantity' => 1,
            'lines' => [['component_product_id' => $raw['id'], 'quantity' => 2]],
        ])->assertStatus(201)->json('data');

        $moDone = $this->withToken($token)->postJson('/api/v1/manufacturing/orders', [
            'bom_id' => $bom['id'],
            'quantity_to_produce' => 1,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/manufacturing/orders/{$moDone['id']}/produce")
            ->assertOk()
            ->assertJsonPath('data.status', 'done');

        // Completed MO cannot be cancelled
        $this->withToken($token)->postJson("/api/v1/manufacturing/orders/{$moDone['id']}/cancel")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'INVALID_MO_STATE');

        $moCancel = $this->withToken($token)->postJson('/api/v1/manufacturing/orders', [
            'bom_id' => $bom['id'],
            'quantity_to_produce' => 3,
        ])->assertStatus(201)->json('data');

        $cancelled = $this->withToken($token)->postJson("/api/v1/manufacturing/orders/{$moCancel['id']}/cancel")
            ->assertOk()
            ->json('data');
        $this->assertSame('cancelled', $cancelled['status']);

        // Export CSV verifies formula sanitization and both lifecycle statuses
        $res = $this->withToken($token)->get('/api/v1/manufacturing/orders/export');
        $res->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('content-type'));

        $csv = $res->streamedContent();
        $this->assertStringContainsString('MO #', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString($moDone['mo_number'], $csv);
        $this->assertStringContainsString($moCancel['mo_number'], $csv);
        $this->assertStringContainsString('cancelled', $csv);

        $cancelAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=manufacturing.order.cancelled')
            ->assertOk()->json('data');
        $this->assertNotEmpty($cancelAudit['items'] ?? $cancelAudit);

        $exportAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=manufacturing.orders.exported')
            ->assertOk()->json('data');
        $this->assertNotEmpty($exportAudit['items'] ?? $exportAudit);
    }

    public function test_enterprise_assets_retired_guard_filtered_listing_and_csv_export(): void
    {
        $token = $this->adminToken();

        $active = $this->withToken($token)->postJson('/api/v1/assets', [
            'asset_tag' => 'AST-42A',
            'name' => 'Core Switch 48P',
            'category' => 'it_hardware',
            'location' => 'IDF-1',
        ])->assertStatus(201)->json('data');

        $retired = $this->withToken($token)->postJson('/api/v1/assets', [
            'asset_tag' => 'AST-42B',
            'name' => '=SUM(A1) Cooling Pump',
            'category' => 'facility',
            'location' => 'Plant Basement',
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->patchJson("/api/v1/assets/{$retired['id']}/status", [
            'condition_status' => 'retired',
        ])->assertOk()->assertJsonPath('data.condition_status', 'retired');

        // Retired asset cannot transition back into maintenance
        $this->withToken($token)->patchJson("/api/v1/assets/{$retired['id']}/status", [
            'condition_status' => 'maintenance',
        ])->assertStatus(422)->assertJsonPath('error.code', 'ASSET_RETIRED');

        // Filter query excludes operational asset
        $filtered = $this->withToken($token)->getJson('/api/v1/assets?condition_status=retired')
            ->assertOk()->json('data');
        $tags = collect($filtered)->pluck('asset_tag')->all();
        $this->assertContains('AST-42B', $tags);
        $this->assertNotContains('AST-42A', $tags);

        // CSV export filters & neutralizes formula payload
        $res = $this->withToken($token)->get('/api/v1/assets/export?condition_status=retired');
        $res->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('content-type'));

        $csv = $res->streamedContent();
        $this->assertStringContainsString('Asset Tag', $csv);
        $this->assertStringContainsString('AST-42B', $csv);
        $this->assertStringNotContainsString('AST-42A', $csv);
        $this->assertStringContainsString("'=SUM(A1) Cooling Pump", $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=assets.exported')
            ->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }
}

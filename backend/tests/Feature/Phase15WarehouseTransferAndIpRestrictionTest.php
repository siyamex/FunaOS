<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase15WarehouseTransferAndIpRestrictionTest extends TestCase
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

    public function test_atomic_inter_warehouse_stock_transfer_and_rollback_guard(): void
    {
        $token = $this->adminToken();

        $product = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'TRF-SKU-01',
            'name' => 'Industrial Sensor',
            'product_type' => 'storable',
            'sale_price' => 150,
            'cost_price' => 80,
        ])->assertStatus(201)->json('data');

        $overview = $this->withToken($token)->getJson('/api/v1/inventory/overview')->assertOk()->json('data');
        $mainWh = $overview['warehouses'][0];

        $northWh = $this->withToken($token)->postJson('/api/v1/inventory/warehouses', [
            'code' => 'WH-NORTH',
            'name' => 'Northern Hub',
        ])->assertStatus(201)->json('data');

        // Seed 20 units into WH-MAIN
        $this->withToken($token)->postJson('/api/v1/inventory/adjust', [
            'product_id' => $product['id'],
            'warehouse_id' => $mainWh['id'],
            'quantity_delta' => 20,
        ])->assertStatus(201);

        // Same-warehouse transfer rejected
        $this->withToken($token)->postJson('/api/v1/inventory/transfer', [
            'product_id' => $product['id'],
            'from_warehouse_id' => $mainWh['id'],
            'to_warehouse_id' => $mainWh['id'],
            'quantity' => 5,
        ])->assertStatus(422)->assertJsonPath('error.code', 'SAME_WAREHOUSE_TRANSFER');

        // Transfer 7 units WH-MAIN -> WH-NORTH
        $this->withToken($token)->postJson('/api/v1/inventory/transfer', [
            'product_id' => $product['id'],
            'from_warehouse_id' => $mainWh['id'],
            'to_warehouse_id' => $northWh['id'],
            'quantity' => 7,
        ])->assertStatus(201);

        // Attempt over-transfer 100 units (> 13 available) -> rolls back cleanly
        $this->withToken($token)->postJson('/api/v1/inventory/transfer', [
            'product_id' => $product['id'],
            'from_warehouse_id' => $mainWh['id'],
            'to_warehouse_id' => $northWh['id'],
            'quantity' => 100,
        ])->assertStatus(422)->assertJsonPath('error.code', 'INSUFFICIENT_STOCK');

        $after = $this->withToken($token)->getJson('/api/v1/inventory/overview')->assertOk()->json('data');
        $mainQuant = collect($after['quants'])->first(fn ($q) => $q['product']['id'] === $product['id'] && $q['warehouse']['code'] === $mainWh['code']);
        $northQuant = collect($after['quants'])->first(fn ($q) => $q['product']['id'] === $product['id'] && $q['warehouse']['code'] === 'WH-NORTH');

        $this->assertSame(0, Decimal::comp((string) $mainQuant['quantity_on_hand'], '13'));
        $this->assertSame(0, Decimal::comp((string) $northQuant['quantity_on_hand'], '7'));
    }

    public function test_tenant_ip_allowlist_restricts_unauthorized_ips_and_allows_matching_cidr(): void
    {
        $token = $this->adminToken();

        $this->withToken($token)->putJson('/api/v1/settings', [
            'group' => 'security',
            'key' => 'allowed_ips',
            'value' => '10.10.0.0/16',
            'scope' => 'tenant',
            'encrypt' => false,
        ])->assertOk();

        // Login from disallowed public IP fails with 403 IP_NOT_ALLOWED
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
            ->postJson('/api/v1/auth/login', [
                'email' => 'admin@funaos.local',
                'password' => 'Admin@123456',
            ])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'IP_NOT_ALLOWED');

        $this->assertDatabaseHas('login_histories', [
            'email' => 'admin@funaos.local',
            'status' => 'blocked',
            'failure_reason' => 'ip_restricted',
        ]);

        // Login from allowed CIDR succeeds
        $this->withServerVariables(['REMOTE_ADDR' => '10.10.5.42'])
            ->postJson('/api/v1/auth/login', [
                'email' => 'admin@funaos.local',
                'password' => 'Admin@123456',
            ])
            ->assertOk()
            ->assertJsonStructure(['data' => ['token']]);
    }
}

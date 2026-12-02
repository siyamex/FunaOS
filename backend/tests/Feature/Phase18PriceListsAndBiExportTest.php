<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase18PriceListsAndBiExportTest extends TestCase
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

    public function test_volume_and_customer_price_lists_resolve_automatically_in_sales_orders(): void
    {
        $token = $this->adminToken();
        $contacts = $this->withToken($token)->getJson('/api/v1/contacts')->assertOk()->json('data');
        $customerId = $contacts[0]['id'];

        $product = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'PL-WIDGET',
            'name' => 'Enterprise Gateway',
            'product_type' => 'storable',
            'sale_price' => 200,
            'cost_price' => 90,
            'tax_rate_percent' => 0,
        ])->assertStatus(201)->json('data');

        // Default volume price list: >= 10 units -> $160
        $this->withToken($token)->postJson('/api/v1/products/price-lists', [
            'name' => 'Volume Break 10+',
            'is_default' => true,
            'items' => [
                ['product_id' => $product['id'], 'min_quantity' => 10, 'unit_price' => 160, 'discount_percent' => 0],
            ],
        ])->assertStatus(201);

        // Customer-specific contract price list: >= 1 unit -> $140
        $this->withToken($token)->postJson('/api/v1/products/price-lists', [
            'name' => 'VIP Partner Contract',
            'contact_id' => $customerId,
            'is_default' => false,
            'items' => [
                ['product_id' => $product['id'], 'min_quantity' => 1, 'unit_price' => 140, 'discount_percent' => 5],
            ],
        ])->assertStatus(201);

        // Customer resolution beats default/base pricing
        $vipResolve = $this->withToken($token)
            ->getJson("/api/v1/products/resolve-price?product_id={$product['id']}&contact_id={$customerId}&quantity=2")
            ->assertOk()
            ->json('data');
        $this->assertSame('customer_price_list', $vipResolve['source']);
        $this->assertSame(0, Decimal::comp((string) $vipResolve['unit_price'], '140'));

        // Unassigned contact at qty 10 resolves default volume break $160
        $volResolve = $this->withToken($token)
            ->getJson("/api/v1/products/resolve-price?product_id={$product['id']}&quantity=10")
            ->assertOk()
            ->json('data');
        $this->assertSame('volume_price_list', $volResolve['source']);
        $this->assertSame(0, Decimal::comp((string) $volResolve['unit_price'], '160'));

        // Sales Order omitting unit_price automatically applies $140 with 5% discount: 2 * 140 * 0.95 = 266.00
        $order = $this->withToken($token)->postJson('/api/v1/sales/orders', [
            'contact_id' => $customerId,
            'lines' => [
                ['product_id' => $product['id'], 'quantity' => 2],
            ],
        ])->assertStatus(201)->json('data');

        $this->assertSame(0, Decimal::comp((string) $order['grand_total'], '266'));
    }

    public function test_bi_report_server_csv_export_streams_sanitized_csv(): void
    {
        $token = $this->adminToken();
        $contacts = $this->withToken($token)->getJson('/api/v1/contacts')->assertOk()->json('data');

        $this->withToken($token)->postJson('/api/v1/invoicing/invoices', [
            'invoice_type' => 'customer_invoice',
            'contact_id' => $contacts[0]['id'],
            'lines' => [['description' => 'BI Check', 'quantity' => 1, 'unit_price' => 100, 'tax_rate_percent' => 0]],
        ])->assertStatus(201);

        $resp = $this->withToken($token)->postJson('/api/v1/reports/export', [
            'data_source' => 'invoices',
            'config' => [],
        ]);

        $resp->assertOk();
        $csv = $resp->streamedContent();
        $this->assertStringContainsString('invoice_number', $csv);
        $this->assertStringContainsString('INV-', $csv);
    }
}

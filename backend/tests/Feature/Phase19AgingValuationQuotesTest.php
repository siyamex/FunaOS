<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase19AgingValuationQuotesTest extends TestCase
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

    public function test_ar_aging_buckets_and_inventory_valuation_reports(): void
    {
        $token = $this->adminToken();
        $contacts = $this->withToken($token)->getJson('/api/v1/contacts')->assertOk()->json('data');

        // Current invoice ($200) + 45-day overdue invoice ($350) -> buckets current=200, days_31_60=350, total_due=550
        $currInv = $this->withToken($token)->postJson('/api/v1/invoicing/invoices', [
            'invoice_type' => 'customer_invoice',
            'contact_id' => $contacts[0]['id'],
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(15)->toDateString(),
            'lines' => [['description' => 'Current Retainer', 'quantity' => 1, 'unit_price' => 200, 'tax_rate_percent' => 0]],
        ])->assertStatus(201)->json('data');
        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$currInv['id']}/post")->assertOk();

        $oldInv = $this->withToken($token)->postJson('/api/v1/invoicing/invoices', [
            'invoice_type' => 'customer_invoice',
            'contact_id' => $contacts[0]['id'],
            'issue_date' => now()->subDays(75)->toDateString(),
            'due_date' => now()->subDays(45)->toDateString(),
            'lines' => [['description' => 'Overdue Phase', 'quantity' => 1, 'unit_price' => 350, 'tax_rate_percent' => 0]],
        ])->assertStatus(201)->json('data');
        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$oldInv['id']}/post")->assertOk();

        $acc = $this->withToken($token)->getJson('/api/v1/accounting/overview')->assertOk()->json('data');
        $ar = $acc['aging']['receivables'];
        $this->assertSame(0, Decimal::comp((string) $ar['buckets']['current'], '200'));
        $this->assertSame(0, Decimal::comp((string) $ar['buckets']['days_31_60'], '350'));
        $this->assertSame(0, Decimal::comp((string) $ar['total_due'], '550'));

        // Stock product valuation in BI Report Builder: 10 units * $45 cost = $450.00
        $prod = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'VAL-SKU-1',
            'name' => 'Valued Unit',
            'product_type' => 'storable',
            'sale_price' => 100,
            'cost_price' => 45,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson('/api/v1/inventory/adjust', [
            'product_id' => $prod['id'],
            'quantity_delta' => 10,
        ])->assertStatus(201);

        $valReport = $this->withToken($token)->postJson('/api/v1/reports/run', [
            'data_source' => 'inventory_valuation',
            'config' => ['sum_field' => 'stock_value'],
        ])->assertOk()->json('data');

        $valuedRow = collect($valReport['rows'])->firstWhere('sku', 'VAL-SKU-1');
        $this->assertNotNull($valuedRow);
        $this->assertSame(0, Decimal::comp((string) $valuedRow['stock_value'], '450'));
        $this->assertSame(0, Decimal::comp((string) $valuedRow['potential_retail_value'], '1000'));
    }

    public function test_quotation_version_revision_and_electronic_acceptance_workflow(): void
    {
        $token = $this->adminToken();
        $contacts = $this->withToken($token)->getJson('/api/v1/contacts')->assertOk()->json('data');

        $prod = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'QT-DEV-01',
            'name' => 'Edge Appliance',
            'product_type' => 'storable',
            'sale_price' => 500,
            'cost_price' => 250,
            'tax_rate_percent' => 0,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson('/api/v1/inventory/adjust', [
            'product_id' => $prod['id'],
            'quantity_delta' => 15,
        ])->assertStatus(201);

        $quote = $this->withToken($token)->postJson('/api/v1/sales/orders', [
            'contact_id' => $contacts[0]['id'],
            'lines' => [['product_id' => $prod['id'], 'quantity' => 2]],
        ])->assertStatus(201)->json('data');

        $this->assertSame(1, $quote['version']);
        $this->assertSame(0, Decimal::comp((string) $quote['grand_total'], '1000'));

        // Revise draft quotation -> version increments to 2, qty 3 -> $1500
        $revised = $this->withToken($token)->postJson("/api/v1/sales/orders/{$quote['id']}/revise", [
            'lines' => [['product_id' => $prod['id'], 'quantity' => 3]],
        ])->assertOk()->json('data');

        $this->assertSame(2, $revised['version']);
        $this->assertSame(0, Decimal::comp((string) $revised['grand_total'], '1500'));

        // Electronic acceptance reserves 3 units & transitions status -> confirmed
        $accepted = $this->withToken($token)->postJson("/api/v1/sales/orders/{$quote['id']}/accept", [
            'accepted_by' => 'Jane Signer (VP Procurement)',
            'acceptance_note' => 'Approved PO-882',
        ])->assertOk()->json('data');

        $this->assertSame('confirmed', $accepted['status']);
        $this->assertStringContainsString('Jane Signer', (string) $accepted['notes']);

        $invOverview = $this->withToken($token)->getJson('/api/v1/inventory/overview')->assertOk()->json('data');
        $quant = collect($invOverview['quants'])->first(fn ($q) => $q['product']['id'] === $prod['id']);
        $this->assertSame(0, Decimal::comp((string) $quant['quantity_reserved'], '3'));
    }
}

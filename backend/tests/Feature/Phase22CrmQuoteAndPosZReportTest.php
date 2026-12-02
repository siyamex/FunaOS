<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase22CrmQuoteAndPosZReportTest extends TestCase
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

    public function test_crm_opportunity_converts_into_linked_sales_quotation_and_logs_activity(): void
    {
        $token = $this->adminToken();

        $lead = $this->withToken($token)->postJson('/api/v1/crm/leads', [
            'title' => 'Global Retail ERP License',
            'contact_name' => 'Global Retail Ltd',
            'email' => 'procurement@globalretail.test',
            'expected_revenue' => 4500,
        ])->assertStatus(201)->json('data');

        $quote = $this->withToken($token)->postJson("/api/v1/crm/leads/{$lead['id']}/convert-quote")
            ->assertStatus(201)
            ->json('data');

        $this->assertSame('draft', $quote['status']);
        $this->assertSame($lead['id'], $quote['opportunity_id']);
        $this->assertSame(0, Decimal::comp((string) $quote['grand_total'], '4500'));
        $this->assertSame('Global Retail Ltd', $quote['contact']['name']);

        // Confirm CRM board reflects linked activity on the opportunity
        $board = $this->withToken($token)->getJson('/api/v1/crm/board')->assertOk()->json('data');
        $updatedLead = collect($board['leads'])->firstWhere('id', $lead['id']);
        $this->assertNotNull($updatedLead);
        $this->assertNotEmpty($updatedLead['contact_id']);
        $this->assertStringContainsString($quote['order_number'], $updatedLead['activities'][0]['summary']);
    }

    public function test_pos_shift_z_report_reconciliation_calculates_cash_card_expected_and_variance(): void
    {
        $token = $this->adminToken();

        // Ensure seeded products & stock
        $prod = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'POS-BAR-01',
            'name' => 'Espresso Machine',
            'product_type' => 'storable',
            'sale_price' => 150,
            'cost_price' => 80,
            'tax_rate_percent' => 0,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson('/api/v1/inventory/adjust', [
            'product_id' => $prod['id'],
            'quantity_delta' => 10,
        ])->assertStatus(201);

        $shift = $this->withToken($token)->postJson('/api/v1/pos/shifts/open', [
            'terminal_code' => 'REG-9',
            'opening_cash' => 200,
        ])->assertStatus(201)->json('data');

        // Cash sale: $150, Card sale: $300 -> Expected Drawer Cash = $200 + $150 = $350
        $this->withToken($token)->postJson('/api/v1/pos/checkout', [
            'pos_shift_id' => $shift['id'],
            'client_tx_id' => 'z-cash-1',
            'payment_method' => 'cash',
            'lines' => [['product_id' => $prod['id'], 'quantity' => 1]],
        ])->assertStatus(201);

        $this->withToken($token)->postJson('/api/v1/pos/checkout', [
            'pos_shift_id' => $shift['id'],
            'client_tx_id' => 'z-card-1',
            'payment_method' => 'card',
            'lines' => [['product_id' => $prod['id'], 'quantity' => 2]],
        ])->assertStatus(201);

        // Close drawer counting $345.00 -> cash_variance should be -5.00
        $closed = $this->withToken($token)->postJson("/api/v1/pos/shifts/{$shift['id']}/close", [
            'closing_cash' => 345,
        ])->assertOk()->json('data');

        $this->assertSame('closed', $closed['status']);
        $this->assertSame(2, $closed['z_report']['order_count']);
        $this->assertSame('150.00', $closed['z_report']['cash_sales']);
        $this->assertSame('300.00', $closed['z_report']['card_sales']);
        $this->assertSame('450.00', $closed['z_report']['total_sales']);
        $this->assertSame('350.00', $closed['z_report']['expected_cash']);
        $this->assertSame('345.00', $closed['z_report']['closing_cash']);
        $this->assertSame('-5.00', $closed['z_report']['cash_variance']);

        // Re-closing closed shift must reject with SHIFT_ALREADY_CLOSED
        $this->withToken($token)->postJson("/api/v1/pos/shifts/{$shift['id']}/close", [
            'closing_cash' => 345,
        ])->assertStatus(422)->assertJsonPath('error.code', 'SHIFT_ALREADY_CLOSED');
    }
}

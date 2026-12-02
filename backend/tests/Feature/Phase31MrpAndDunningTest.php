<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase31MrpAndDunningTest extends TestCase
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

    public function test_manufacturing_mrp_availability_detects_shortages_and_clears_after_stock_receipt(): void
    {
        $token = $this->adminToken();

        $component = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'COMP-ALU-01',
            'name' => 'Aluminum Frame Bar',
            'product_type' => 'storable',
            'sale_price' => 45,
            'cost_price' => 25,
            'tax_rate_percent' => 0,
        ])->assertStatus(201)->json('data');

        $finished = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'FIN-RACK-01',
            'name' => 'Assembled Server Rack',
            'product_type' => 'storable',
            'sale_price' => 300,
            'cost_price' => 150,
            'tax_rate_percent' => 0,
        ])->assertStatus(201)->json('data');

        // Start with 3 units of raw material on hand
        $this->withToken($token)->postJson('/api/v1/inventory/adjust', [
            'product_id' => $component['id'],
            'quantity_delta' => 3,
        ])->assertStatus(201);

        $bom = $this->withToken($token)->postJson('/api/v1/manufacturing/boms', [
            'code' => 'BOM-RACK-01',
            'product_id' => $finished['id'],
            'quantity' => 1,
            'lines' => [
                ['component_product_id' => $component['id'], 'quantity' => 5],
            ],
        ])->assertStatus(201)->json('data');

        // Schedule 2 finished units => requires 10 component units (short 7 => cost 7 * 25 = 175.00)
        $mo = $this->withToken($token)->postJson('/api/v1/manufacturing/orders', [
            'bom_id' => $bom['id'],
            'quantity_to_produce' => 2,
        ])->assertStatus(201)->json('data');

        $avail1 = $this->withToken($token)
            ->getJson("/api/v1/manufacturing/orders/{$mo['id']}/availability")
            ->assertOk()
            ->json('data');

        $this->assertFalse($avail1['ready']);
        $this->assertSame(1, $avail1['shortages_count']);
        $this->assertSame('175.00', $avail1['total_shortage_cost']);
        $this->assertSame(0, Decimal::comp((string) $avail1['components'][0]['required_qty'], '10'));
        $this->assertSame(0, Decimal::comp((string) $avail1['components'][0]['available_qty'], '3'));
        $this->assertSame(0, Decimal::comp((string) $avail1['components'][0]['shortage_qty'], '7'));

        $overview = $this->withToken($token)->getJson('/api/v1/manufacturing/overview')->assertOk()->json('data');
        $moRow = collect($overview['orders'])->firstWhere('id', $mo['id']);
        $this->assertFalse($moRow['mrp_ready']);
        $this->assertSame(1, $moRow['shortages_count']);

        // Replenish remaining 7 units
        $this->withToken($token)->postJson('/api/v1/inventory/adjust', [
            'product_id' => $component['id'],
            'quantity_delta' => 7,
        ])->assertStatus(201);

        $avail2 = $this->withToken($token)
            ->getJson("/api/v1/manufacturing/orders/{$mo['id']}/availability")
            ->assertOk()
            ->json('data');

        $this->assertTrue($avail2['ready']);
        $this->assertSame(0, $avail2['shortages_count']);
        $this->assertSame('0.00', $avail2['total_shortage_cost']);
        $this->assertTrue($avail2['components'][0]['sufficient']);
    }

    public function test_overdue_ar_dunning_guards_future_due_and_dispatches_reminders(): void
    {
        $token = $this->adminToken();
        $customers = $this->withToken($token)->getJson('/api/v1/contacts?role=customer')->assertOk()->json('data');

        $invOverdue = $this->withToken($token)->postJson('/api/v1/invoicing/invoices', [
            'invoice_type' => 'customer_invoice',
            'contact_id' => $customers[0]['id'],
            'issue_date' => now()->subDays(42)->toDateString(),
            'due_date' => now()->subDays(12)->toDateString(),
            'lines' => [
                ['description' => 'Overdue Retainer', 'quantity' => 1, 'unit_price' => 500, 'tax_rate_percent' => 0],
            ],
        ])->assertStatus(201)->json('data');
        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$invOverdue['id']}/post")->assertOk();

        $invFuture = $this->withToken($token)->postJson('/api/v1/invoicing/invoices', [
            'invoice_type' => 'customer_invoice',
            'contact_id' => $customers[0]['id'],
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(15)->toDateString(),
            'lines' => [
                ['description' => 'Upcoming Milestone', 'quantity' => 1, 'unit_price' => 300, 'tax_rate_percent' => 0],
            ],
        ])->assertStatus(201)->json('data');
        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$invFuture['id']}/post")->assertOk();

        // Not-yet-due invoice rejected without force flag
        $this->withToken($token)
            ->postJson("/api/v1/invoicing/invoices/{$invFuture['id']}/remind")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'INVOICE_NOT_OVERDUE');

        // Single reminder succeeds for overdue invoice
        $single = $this->withToken($token)
            ->postJson("/api/v1/invoicing/invoices/{$invOverdue['id']}/remind", ['note' => 'First call'])
            ->assertOk()
            ->json('data');

        $this->assertSame($invOverdue['invoice_number'], $single['invoice_number']);
        $this->assertSame(12, $single['days_overdue']);
        $this->assertSame('500.00', $single['amount_due']);

        // Batch dunning processes only open overdue invoices
        $batch = $this->withToken($token)
            ->postJson('/api/v1/invoicing/dunning')
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $batch['reminded_count']);
        $this->assertSame('500.00', $batch['total_overdue_amount']);
        $this->assertSame($invOverdue['id'], $batch['invoices'][0]['id']);

        $notifications = $this->withToken($token)->getJson('/api/v1/notifications')->assertOk()->json('data');
        $this->assertNotEmpty(collect($notifications['items'] ?? $notifications)->where('type', 'invoicing_dunning'));

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=invoicing.dunning.sent')->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }
}

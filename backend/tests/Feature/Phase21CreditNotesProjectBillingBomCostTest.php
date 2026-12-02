<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase21CreditNotesProjectBillingBomCostTest extends TestCase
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

    public function test_one_click_credit_note_reverses_posted_invoice_and_trial_balance(): void
    {
        $token = $this->adminToken();
        $contacts = $this->withToken($token)->getJson('/api/v1/contacts')->assertOk()->json('data');

        $invoice = $this->withToken($token)->postJson('/api/v1/invoicing/invoices', [
            'invoice_type' => 'customer_invoice',
            'contact_id' => $contacts[0]['id'],
            'lines' => [['description' => 'Annual License', 'quantity' => 2, 'unit_price' => 250, 'tax_rate_percent' => 10]],
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$invoice['id']}/post")->assertOk();

        // Issue immediate credit note for the posted invoice ($500 sub + $50 tax = $550)
        $creditNote = $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$invoice['id']}/credit-note", [
            'post_immediately' => true,
        ])->assertStatus(201)->json('data');

        $this->assertSame('customer_credit_note', $creditNote['invoice_type']);
        $this->assertSame('posted', $creditNote['status']);
        $this->assertSame(0, Decimal::comp((string) $creditNote['grand_total'], '550'));

        // Net Accounts Receivable and Revenue balances should cancel to 0.00
        $acc = $this->withToken($token)->getJson('/api/v1/accounting/overview')->assertOk()->json('data');
        $this->assertTrue($acc['statements']['trial_balance']['is_balanced']);
        $arRow = collect($acc['statements']['trial_balance']['rows'])->firstWhere('code', '1100');
        $this->assertNotNull($arRow);
        $this->assertSame(0, Decimal::comp((string) $arRow['balance'], '0'));
    }

    public function test_project_billable_timesheets_invoice_and_bom_unit_cost_rollup(): void
    {
        $token = $this->adminToken();
        $contacts = $this->withToken($token)->getJson('/api/v1/contacts')->assertOk()->json('data');

        // 1. Project with hourly rate $120, 3.5 billable hrs + 2 non-billable hrs -> Invoice total $420.00
        $project = $this->withToken($token)->postJson('/api/v1/projects', [
            'code' => 'ERP-IMP',
            'name' => 'ERP Rollout',
            'budget_amount' => 10000,
            'hourly_rate' => 120,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/projects/{$project['id']}/timesheets", [
            'hours' => 3.5,
            'is_billable' => true,
            'description' => 'Data migration scripting',
        ])->assertStatus(201);

        $this->withToken($token)->postJson("/api/v1/projects/{$project['id']}/timesheets", [
            'hours' => 2,
            'is_billable' => false,
            'description' => 'Internal alignment',
        ])->assertStatus(201);

        $prjInvoice = $this->withToken($token)->postJson("/api/v1/projects/{$project['id']}/invoice", [
            'contact_id' => $contacts[0]['id'],
            'tax_rate_percent' => 0,
        ])->assertStatus(201)->json('data');

        $this->assertSame('draft', $prjInvoice['status']);
        $this->assertCount(1, $prjInvoice['lines']);
        $this->assertSame(0, Decimal::comp((string) $prjInvoice['grand_total'], '420'));

        // 2. Manufacturing BOM cost rollup: BOM qty 2 using 4x $12.50 + 2x $30.00 = $110 total => $55.00 unit_bom_cost
        $compA = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'CMP-CHASSIS',
            'name' => 'Aluminum Chassis',
            'product_type' => 'storable',
            'sale_price' => 25,
            'cost_price' => 12.50,
        ])->assertStatus(201)->json('data');

        $compB = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'CMP-BOARD',
            'name' => 'Control Board',
            'product_type' => 'storable',
            'sale_price' => 60,
            'cost_price' => 30.00,
        ])->assertStatus(201)->json('data');

        $finished = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'FIN-SENSOR',
            'name' => 'Smart Sensor Node',
            'product_type' => 'storable',
            'sale_price' => 199,
            'cost_price' => 55,
        ])->assertStatus(201)->json('data');

        $wc = $this->withToken($token)->postJson('/api/v1/manufacturing/work-centers', [
            'code' => 'WC-ASM',
            'name' => 'Assembly Line A',
            'cost_per_hour' => 85,
        ])->assertStatus(201)->json('data');
        $this->assertSame('WC-ASM', $wc['code']);

        $this->withToken($token)->postJson('/api/v1/manufacturing/boms', [
            'code' => 'BOM-SNS-2',
            'product_id' => $finished['id'],
            'quantity' => 2,
            'lines' => [
                ['component_product_id' => $compA['id'], 'quantity' => 4],
                ['component_product_id' => $compB['id'], 'quantity' => 2],
            ],
        ])->assertStatus(201);

        $mfg = $this->withToken($token)->getJson('/api/v1/manufacturing/overview')->assertOk()->json('data');
        $bom = collect($mfg['boms'])->firstWhere('code', 'BOM-SNS-2');
        $this->assertNotNull($bom);
        $this->assertSame(0, Decimal::comp((string) $bom['total_component_cost'], '110'));
        $this->assertSame(0, Decimal::comp((string) $bom['unit_bom_cost'], '55'));
    }
}

<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Inventory\Models\StockQuant;
use App\Modules\Products\Models\Product;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase2OrderToCashTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    public function test_end_to_end_crm_to_sales_delivery_invoice_payment_and_ledger(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        $customer = Contact::query()->withoutGlobalScopes()->where('is_customer', true)->firstOrFail();
        $product = Product::query()->withoutGlobalScopes()->where('sku', 'HW-POS-100')->firstOrFail();

        // 1. Create CRM Lead & advance to Won
        $board = $this->withToken($token)->getJson('/api/v1/crm/board')->assertOk();
        $wonStage = collect($board->json('data.pipeline.stages'))->firstWhere('is_won', true);

        $lead = $this->withToken($token)->postJson('/api/v1/crm/leads', [
            'title' => 'Northstar POS Rollout',
            'contact_id' => $customer->id,
            'expected_revenue' => 4250,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/crm/leads/{$lead['id']}/stage", [
            'stage_id' => $wonStage['id'],
        ])->assertOk()->assertJsonPath('data.status', 'won');

        // 2. Create Sales Order (5 units @ 850 + 10% tax = 4250 + 425 = 4675)
        $order = $this->withToken($token)->postJson('/api/v1/sales/orders', [
            'contact_id' => $customer->id,
            'opportunity_id' => $lead['id'],
            'lines' => [
                ['product_id' => $product->id, 'quantity' => 5],
            ],
        ])->assertStatus(201)->json('data');

        $this->assertSame(0, Decimal::comp($order['grand_total'], '4675.000000'));

        // 3. Confirm Sales Order (reserves 5 units out of 20)
        $this->withToken($token)->postJson("/api/v1/sales/orders/{$order['id']}/confirm")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed');

        $quantAfterConfirm = StockQuant::query()->withoutGlobalScopes()->where('product_id', $product->id)->firstOrFail();
        $this->assertSame(0, Decimal::comp($quantAfterConfirm->quantity_reserved, '5'));
        $this->assertSame(0, Decimal::comp($quantAfterConfirm->quantity_on_hand, '20'));

        // 4. Deliver Order (decrements on-hand to 15 and clears reservation)
        $this->withToken($token)->postJson("/api/v1/sales/orders/{$order['id']}/deliver")
            ->assertOk()
            ->assertJsonPath('data.status', 'delivered');

        $quantAfterDeliver = StockQuant::query()->withoutGlobalScopes()->where('product_id', $product->id)->firstOrFail();
        $this->assertSame(0, Decimal::comp($quantAfterDeliver->quantity_on_hand, '15'));
        $this->assertSame(0, Decimal::comp($quantAfterDeliver->quantity_reserved, '0'));

        // 5. Generate & Post Customer Invoice -> creates balanced double-entry journal
        $invoice = $this->withToken($token)->postJson("/api/v1/sales/orders/{$order['id']}/invoice")
            ->assertStatus(201)->json('data');

        $postedInvoice = $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$invoice['id']}/post")
            ->assertOk()
            ->assertJsonPath('data.status', 'posted')
            ->json('data');

        $this->assertNotNull($postedInvoice['journal_entry_id']);

        // 6. Partial payment (2000) then final payment (2675)
        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$invoice['id']}/payments", [
            'amount' => 2000,
            'method' => 'bank_transfer',
        ])->assertStatus(201)
            ->assertJsonPath('data.invoice.status', 'partial');

        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$invoice['id']}/payments", [
            'amount' => 2675,
            'method' => 'bank_transfer',
        ])->assertStatus(201)
            ->assertJsonPath('data.invoice.status', 'paid');

        // 7. Verify Accounting Trial Balance, P&L Revenue (4250), and Balance Sheet equation
        $accounting = $this->withToken($token)->getJson('/api/v1/accounting/overview')->assertOk()->json('data');
        $statements = $accounting['statements'];

        $this->assertTrue($statements['trial_balance']['is_balanced']);
        $this->assertTrue($statements['balance_sheet']['is_balanced']);
        $this->assertSame(0, Decimal::comp($statements['profit_and_loss']['revenue'], '4250'));
    }
}

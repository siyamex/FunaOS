<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Inventory\Models\StockQuant;
use App\Modules\Products\Models\Product;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase2ProcureToPayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    public function test_procure_to_pay_enforces_three_way_match_and_updates_inventory(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        $supplier = Contact::query()->withoutGlobalScopes()->where('is_supplier', true)->firstOrFail();
        $product = Product::query()->withoutGlobalScopes()->where('sku', 'HW-POS-100')->firstOrFail();

        // 1. Create Purchase Request for 10 units @ 520
        $po = $this->withToken($token)->postJson('/api/v1/purchase/orders', [
            'supplier_id' => $supplier->id,
            'lines' => [
                ['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 520],
            ],
        ])->assertStatus(201)->json('data');

        // 2. Approve PO
        $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po['id']}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'ordered');

        // 3. Attempting to generate vendor bill BEFORE receipt must fail 3-Way Match
        $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po['id']}/bill")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'THREE_WAY_MATCH_FAILED');

        // 4. Receive Goods -> stock increases from 20 to 30
        $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po['id']}/receive")
            ->assertOk()
            ->assertJsonPath('data.status', 'received');

        $quant = StockQuant::query()->withoutGlobalScopes()->where('product_id', $product->id)->firstOrFail();
        $this->assertSame(0, Decimal::comp($quant->quantity_on_hand, '30'));

        // 5. Generate Vendor Bill (3-way match passes), post, and pay
        $bill = $this->withToken($token)->postJson("/api/v1/purchase/orders/{$po['id']}/bill")
            ->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$bill['id']}/post")
            ->assertOk()
            ->assertJsonPath('data.status', 'posted');

        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$bill['id']}/payments", [
            'amount' => $bill['grand_total'],
            'method' => 'bank_transfer',
        ])->assertStatus(201)
            ->assertJsonPath('data.invoice.status', 'paid');
    }
}

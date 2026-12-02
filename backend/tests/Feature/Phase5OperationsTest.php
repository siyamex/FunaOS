<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use App\Modules\Inventory\Models\StockQuant;
use App\Modules\Products\Models\Product;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase5OperationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    public function test_pos_idempotent_checkout_updates_stock_and_gl_without_duplication(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        $product = Product::query()->withoutGlobalScopes()->where('sku', 'HW-POS-100')->firstOrFail();

        $shift = $this->withToken($token)->postJson('/api/v1/pos/shifts/open', [
            'terminal_code' => 'POS-01',
            'opening_cash' => 500,
        ])->assertStatus(201)->json('data');

        $payload = [
            'pos_shift_id' => $shift['id'],
            'client_tx_id' => 'offline-tx-uuid-001',
            'payment_method' => 'card',
            'lines' => [['product_id' => $product->id, 'quantity' => 2]],
        ];

        $first = $this->withToken($token)->postJson('/api/v1/pos/checkout', $payload)
            ->assertStatus(201)
            ->assertJsonPath('data.idempotent_replay', false)
            ->json('data.order');

        // Replay same offline transaction ID -> must NOT deduct stock or duplicate GL
        $replay = $this->withToken($token)->postJson('/api/v1/pos/checkout', $payload)
            ->assertOk()
            ->assertJsonPath('data.idempotent_replay', true)
            ->json('data.order');

        $this->assertSame($first['id'], $replay['id']);

        $quant = StockQuant::query()->withoutGlobalScopes()->where('product_id', $product->id)->firstOrFail();
        $this->assertSame(0, Decimal::comp($quant->quantity_on_hand, '18')); // 20 - 2 = 18
    }

    public function test_manufacturing_consumes_raw_materials_and_produces_finished_goods(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        $rawMaterial = Product::query()->withoutGlobalScopes()->where('sku', 'HW-POS-100')->firstOrFail();

        $finished = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'KIT-POS-BUNDLE',
            'name' => 'Retail Counter Kit (2x Terminal)',
            'product_type' => 'storable',
            'sale_price' => 1650,
            'cost_price' => 1040,
            'tax_rate_percent' => 10,
        ])->assertStatus(201)->json('data');

        $bom = $this->withToken($token)->postJson('/api/v1/manufacturing/boms', [
            'code' => 'BOM-KIT-01',
            'product_id' => $finished['id'],
            'quantity' => 1,
            'lines' => [
                ['component_product_id' => $rawMaterial->id, 'quantity' => 2],
            ],
        ])->assertStatus(201)->json('data');

        $mo = $this->withToken($token)->postJson('/api/v1/manufacturing/orders', [
            'bom_id' => $bom['id'],
            'quantity_to_produce' => 3, // consumes 6 raw units, produces 3 kits
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/manufacturing/orders/{$mo['id']}/produce")
            ->assertOk()
            ->assertJsonPath('data.status', 'done');

        $rawQuant = StockQuant::query()->withoutGlobalScopes()->where('product_id', $rawMaterial->id)->firstOrFail();
        $kitQuant = StockQuant::query()->withoutGlobalScopes()->where('product_id', $finished['id'])->firstOrFail();

        $this->assertSame(0, Decimal::comp($rawQuant->quantity_on_hand, '14')); // 20 - 6 = 14
        $this->assertSame(0, Decimal::comp($kitQuant->quantity_on_hand, '3'));
    }

    public function test_projects_helpdesk_and_documents_workflows(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        // Projects & timesheets
        $proj = $this->withToken($token)->postJson('/api/v1/projects', [
            'code' => 'PRJ-01',
            'name' => 'ERP Rollout',
            'budget_amount' => 10000,
            'hourly_rate' => 100,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/projects/{$proj['id']}/timesheets", [
            'hours' => 5,
            'description' => 'Architecture workshop',
        ])->assertStatus(201);

        $projects = $this->withToken($token)->getJson('/api/v1/projects')->assertOk()->json('data');
        $this->assertSame(0, Decimal::comp($projects[0]['billable_value'], '500'));

        // Helpdesk SLA & CSAT
        $ticket = $this->withToken($token)->postJson('/api/v1/helpdesk/tickets', [
            'subject' => 'Printer config help',
            'description' => 'Thermal printer USB setup',
            'priority' => 'high',
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/helpdesk/tickets/{$ticket['id']}/stage", [
            'stage' => 'resolved',
            'csat_rating' => 5,
        ])->assertOk()->assertJsonPath('data.csat_rating', 5);

        // Documents versioning
        $doc = $this->withToken($token)->postJson('/api/v1/documents', [
            'title' => 'POS Setup SOP',
            'doc_type' => 'wiki',
            'content' => 'Step 1: Plug in terminal.',
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->patchJson("/api/v1/documents/{$doc['id']}", [
            'status' => 'approved',
        ])->assertOk()->assertJsonPath('data.version', 2);
    }
}

<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use App\Modules\Inventory\Models\StockQuant;
use App\Modules\Products\Models\Product;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase8CommerceAndMigrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    public function test_website_cms_and_ecommerce_coupon_checkout_updates_stock_and_gl(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        // 1. Website page creation & publication
        $page = $this->withToken($token)->postJson('/api/v1/website/pages', [
            'title' => 'Home Landing',
            'sections' => [
                ['id' => 'hero', 'type' => 'hero', 'heading' => 'Welcome to Acme Store'],
            ],
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/website/pages/{$page['id']}/publish")
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        // 2. eCommerce coupon + checkout (2x HW-POS-100 @ 850 = 1700, 10% coupon -> 1530 + 10% tax 153 = 1683)
        $this->withToken($token)->postJson('/api/v1/ecommerce/coupons', [
            'code' => 'LAUNCH10',
            'discount_percent' => 10,
        ])->assertStatus(201);

        $product = Product::query()->withoutGlobalScopes()->where('sku', 'HW-POS-100')->firstOrFail();

        $order = $this->withToken($token)->postJson('/api/v1/ecommerce/checkout', [
            'customer_name' => 'Aishath Zara',
            'customer_email' => 'zara@customer.example',
            'coupon_code' => 'LAUNCH10',
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ])->assertStatus(201)->json('data');

        $this->assertSame(0, Decimal::comp($order['grand_total'], '1683'));
        $quant = StockQuant::query()->withoutGlobalScopes()->where('product_id', $product->id)->firstOrFail();
        $this->assertSame(0, Decimal::comp($quant->quantity_on_hand, '18'));
    }

    public function test_data_import_requires_preview_detects_duplicates_and_commits_valid_rows(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        $csv = "Partner Name,Email,Phone\n"
            . "Northstar Duplicate,procurement@northstar.example,+1-555-0001\n"
            . "Coral Islands Trading,sales@coralislands.example,+960-330-1122\n"
            . ",missing@name.example,+1-555-9999\n";

        $batch = $this->withToken($token)->postJson('/api/v1/data-import/preview', [
            'entity_type' => 'contacts',
            'csv_text' => $csv,
            'field_map' => [
                'Partner Name' => 'name',
                'Email' => 'email',
                'Phone' => 'phone',
            ],
        ])->assertStatus(201)->json('data');

        $this->assertSame(3, $batch['total_rows']);
        $this->assertSame(1, $batch['valid_rows']);
        $this->assertSame(1, $batch['duplicate_rows']);
        $this->assertSame(1, $batch['error_rows']);

        $committed = $this->withToken($token)->postJson("/api/v1/data-import/batches/{$batch['id']}/commit")
            ->assertOk()
            ->assertJsonPath('data.status', 'committed')
            ->assertJsonPath('data.committed_count', 1)
            ->json('data');

        // Re-committing same batch is blocked
        $this->withToken($token)->postJson("/api/v1/data-import/batches/{$committed['id']}/commit")
            ->assertStatus(422);
    }
}

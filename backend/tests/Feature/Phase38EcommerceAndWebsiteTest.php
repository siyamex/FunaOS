<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase38EcommerceAndWebsiteTest extends TestCase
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

    public function test_ecommerce_order_fulfillment_status_and_orders_csv_export(): void
    {
        $token = $this->adminToken();

        $prod = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'WEB-ITEM-38',
            'name' => 'Smart Hub',
            'product_type' => 'storable',
            'sale_price' => 100,
            'cost_price' => 40,
            'tax_rate_percent' => 0,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson('/api/v1/inventory/adjust', [
            'product_id' => $prod['id'],
            'quantity_delta' => 10,
        ])->assertStatus(201);

        $order = $this->withToken($token)->postJson('/api/v1/ecommerce/checkout', [
            'customer_name' => '=Web Formula Buyer',
            'customer_email' => 'buyer38@example.com',
            'items' => [['product_id' => $prod['id'], 'quantity' => 2]],
        ])->assertStatus(201)->json('data');

        $this->assertSame('paid', $order['status']);

        $shipped = $this->withToken($token)
            ->patchJson("/api/v1/ecommerce/orders/{$order['id']}/status", ['status' => 'shipped'])
            ->assertOk()
            ->json('data');

        $this->assertSame('shipped', $shipped['status']);

        $csvResp = $this->withToken($token)->get('/api/v1/ecommerce/orders/export');
        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));
        $csv = $csvResp->streamedContent();
        $this->assertStringContainsString($order['order_number'], $csv);
        $this->assertStringContainsString("'=Web Formula Buyer", $csv);
        $this->assertStringContainsString('shipped', $csv);
        $this->assertStringContainsString('200.00', $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=ecommerce.order.status_updated')->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }

    public function test_website_cms_publish_unpublish_and_blog_post_audit(): void
    {
        $token = $this->adminToken();

        $page = $this->withToken($token)->postJson('/api/v1/website/pages', [
            'title' => 'Product Launch',
            'sections' => [['id' => 'hero', 'type' => 'hero', 'heading' => 'Launch Day']],
        ])->assertStatus(201)->json('data');

        $this->assertSame('draft', $page['status']);

        $published = $this->withToken($token)
            ->postJson("/api/v1/website/pages/{$page['id']}/publish")
            ->assertOk()
            ->json('data');

        $this->assertSame('published', $published['status']);
        $this->assertSame(2, $published['version']);

        $unpublished = $this->withToken($token)
            ->postJson("/api/v1/website/pages/{$page['id']}/unpublish")
            ->assertOk()
            ->json('data');

        $this->assertSame('draft', $unpublished['status']);

        $this->withToken($token)->postJson('/api/v1/website/posts', [
            'title' => 'Release Notes v2',
            'body' => 'Highlights from Phase 38.',
            'publish' => true,
        ])->assertStatus(201)->assertJsonPath('data.status', 'published');

        $unpubAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=website.page.unpublished')->assertOk()->json('data');
        $this->assertNotEmpty($unpubAudit['items'] ?? $unpubAudit);

        $postAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=website.post.created')->assertOk()->json('data');
        $this->assertNotEmpty($postAudit['items'] ?? $postAudit);
    }
}

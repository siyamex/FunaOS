<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase29WebhookPingAndCouponToggleTest extends TestCase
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

    public function test_signed_webhook_test_ping_and_ssrf_guard(): void
    {
        $token = $this->adminToken();
        $this->withToken($token)->postJson('/api/v1/modules/webhooks/install')->assertOk();

        // SSRF block: localhost / private metadata IPs must reject with UNSAFE_WEBHOOK_URL
        $this->withToken($token)->postJson('/api/v1/webhooks', [
            'name' => 'Blocked SSRF',
            'url' => 'http://169.254.169.254/latest/meta-data/',
            'events' => ['iam.user.created'],
        ])->assertStatus(422)->assertJsonPath('error.code', 'UNSAFE_WEBHOOK_URL');

        $ep = $this->withToken($token)->postJson('/api/v1/webhooks', [
            'name' => 'Billing Listener',
            'url' => 'https://hooks.partner.test/funa-events',
            'events' => ['invoicing.posted'],
            'secret' => 'whsec_test_secret_12345',
        ])->assertStatus(201)->json('data');

        Http::fake([
            'https://hooks.partner.test/funa-events' => Http::response(['ok' => true], 202),
        ]);

        $ping = $this->withToken($token)->postJson("/api/v1/webhooks/{$ep['id']}/test")
            ->assertOk()
            ->json('data');

        $this->assertSame(202, $ping['status_code']);
        $this->assertTrue($ping['delivered']);
        $this->assertStringStartsWith('sha256=', $ping['signature']);
        $this->assertSame(202, $ping['endpoint']['last_status_code']);
        $this->assertNotNull($ping['endpoint']['last_triggered_at']);

        Http::assertSent(function ($request) use ($ping) {
            return $request->url() === 'https://hooks.partner.test/funa-events'
                && $request->hasHeader('X-FunaOS-Event', 'webhooks.ping')
                && $request->hasHeader('X-FunaOS-Signature', $ping['signature']);
        });
    }

    public function test_ecommerce_coupon_toggle_blocks_checkout_when_paused(): void
    {
        $token = $this->adminToken();

        $prod = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'ECO-PROMO-1',
            'name' => 'Smart Desk Lamp',
            'product_type' => 'storable',
            'sale_price' => 100,
            'cost_price' => 50,
            'tax_rate_percent' => 0,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson('/api/v1/inventory/adjust', [
            'product_id' => $prod['id'],
            'quantity_delta' => 10,
        ])->assertStatus(201);

        $coupon = $this->withToken($token)->postJson('/api/v1/ecommerce/coupons', [
            'code' => 'FLASH20',
            'discount_percent' => 20,
        ])->assertStatus(201)->json('data');
        $this->assertTrue($coupon['is_active']);

        // Pause coupon -> checkout with FLASH20 must reject with INVALID_COUPON
        $paused = $this->withToken($token)->postJson("/api/v1/ecommerce/coupons/{$coupon['id']}/toggle")
            ->assertOk()
            ->json('data');
        $this->assertFalse($paused['is_active']);

        $this->withToken($token)->postJson('/api/v1/ecommerce/checkout', [
            'customer_name' => 'Jane Shopper',
            'customer_email' => 'jane@shop.test',
            'coupon_code' => 'FLASH20',
            'items' => [['product_id' => $prod['id'], 'quantity' => 1]],
        ])->assertStatus(422)->assertJsonPath('error.code', 'INVALID_COUPON');

        // Re-activate coupon -> checkout succeeds with 20% discount ($80.00)
        $this->withToken($token)->postJson("/api/v1/ecommerce/coupons/{$coupon['id']}/toggle")
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $order = $this->withToken($token)->postJson('/api/v1/ecommerce/checkout', [
            'customer_name' => 'Jane Shopper',
            'customer_email' => 'jane@shop.test',
            'coupon_code' => 'FLASH20',
            'items' => [['product_id' => $prod['id'], 'quantity' => 1]],
        ])->assertStatus(201)->json('data');

        $this->assertSame('80.00', number_format((float) $order['grand_total'], 2, '.', ''));
    }
}

<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase23RmaReturnAndHrHiringTest extends TestCase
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

    public function test_sales_rma_return_restores_inventory_and_posts_credit_note(): void
    {
        $token = $this->adminToken();
        $contacts = $this->withToken($token)->getJson('/api/v1/contacts')->assertOk()->json('data');

        $prod = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'RMA-DEV-1',
            'name' => 'Gateway Router',
            'product_type' => 'storable',
            'sale_price' => 200,
            'cost_price' => 110,
            'tax_rate_percent' => 0,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson('/api/v1/inventory/adjust', [
            'product_id' => $prod['id'],
            'quantity_delta' => 10,
        ])->assertStatus(201);

        $order = $this->withToken($token)->postJson('/api/v1/sales/orders', [
            'contact_id' => $contacts[0]['id'],
            'lines' => [['product_id' => $prod['id'], 'quantity' => 3]],
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/sales/orders/{$order['id']}/confirm")->assertOk();
        $this->withToken($token)->postJson("/api/v1/sales/orders/{$order['id']}/deliver")->assertOk();
        $inv = $this->withToken($token)->postJson("/api/v1/sales/orders/{$order['id']}/invoice")->assertStatus(201)->json('data');
        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$inv['id']}/post")->assertOk();

        // Confirm stock dropped 10 -> 7 after delivery
        $invMid = $this->withToken($token)->getJson('/api/v1/inventory/overview')->assertOk()->json('data');
        $quantMid = collect($invMid['quants'])->firstWhere('product_id', $prod['id']);
        $this->assertSame(0, Decimal::comp((string) $quantMid['quantity_on_hand'], '7'));

        // Execute RMA return on invoiced order
        $rma = $this->withToken($token)->postJson("/api/v1/sales/orders/{$order['id']}/return", [
            'issue_credit_note' => true,
            'notes' => 'Customer requested full hardware return',
        ])->assertOk()->json('data');

        $this->assertSame('cancelled', $rma['order']['status']);
        $this->assertNotNull($rma['credit_note']);
        $this->assertSame('customer_credit_note', $rma['credit_note']['invoice_type']);
        $this->assertSame('posted', $rma['credit_note']['status']);
        $this->assertSame(0, Decimal::comp((string) $rma['credit_note']['grand_total'], '600'));

        // Stock restored back to 10
        $invAfter = $this->withToken($token)->getJson('/api/v1/inventory/overview')->assertOk()->json('data');
        $quantAfter = collect($invAfter['quants'])->firstWhere('product_id', $prod['id']);
        $this->assertSame(0, Decimal::comp((string) $quantAfter['quantity_on_hand'], '10'));
    }

    public function test_hr_applicant_hiring_promotes_candidate_to_active_employee(): void
    {
        $token = $this->adminToken();

        $job = $this->withToken($token)->postJson('/api/v1/hr/jobs', [
            'title' => 'Staff Backend Engineer',
            'employment_type' => 'full_time',
        ])->assertStatus(201)->json('data');

        $applicant = $this->withToken($token)->postJson("/api/v1/hr/jobs/{$job['id']}/applicants", [
            'full_name' => 'Amina Nizam',
            'email' => 'amina.nizam@candidate.test',
        ])->assertStatus(201)->json('data');

        $hired = $this->withToken($token)->postJson("/api/v1/hr/applicants/{$applicant['id']}/hire", [
            'base_salary' => 6200,
        ])->assertStatus(201)->json('data');

        $this->assertSame('hired', $hired['applicant']['stage']);
        $this->assertSame('active', $hired['employee']['status']);
        $this->assertSame('Staff Backend Engineer', $hired['employee']['job_title']);
        $this->assertSame(0, Decimal::comp((string) $hired['employee']['base_salary'], '6200'));

        // Duplicate hire must be blocked
        $this->withToken($token)->postJson("/api/v1/hr/applicants/{$applicant['id']}/hire")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'APPLICANT_ALREADY_HIRED');
    }
}

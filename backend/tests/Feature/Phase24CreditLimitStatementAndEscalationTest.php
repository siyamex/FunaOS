<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase24CreditLimitStatementAndEscalationTest extends TestCase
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

    public function test_customer_credit_limit_enforcement_and_contact_360_statement(): void
    {
        $token = $this->adminToken();

        // Customer with $500 credit limit
        $customer = $this->withToken($token)->postJson('/api/v1/contacts', [
            'type' => 'company',
            'name' => 'Capped Partner LLC',
            'email' => 'ap@cappedpartner.test',
            'is_customer' => true,
            'credit_limit' => 500,
        ])->assertStatus(201)->json('data');

        // Post $300 open invoice
        $inv = $this->withToken($token)->postJson('/api/v1/invoicing/invoices', [
            'invoice_type' => 'customer_invoice',
            'contact_id' => $customer['id'],
            'lines' => [['description' => 'Prior Retainer', 'quantity' => 1, 'unit_price' => 300, 'tax_rate_percent' => 0]],
        ])->assertStatus(201)->json('data');
        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$inv['id']}/post")->assertOk();

        // Statement should reflect Open AR 300.00, Available Credit 200.00
        $stmt = $this->withToken($token)->getJson("/api/v1/contacts/{$customer['id']}/statement")->assertOk()->json('data');
        $this->assertSame('300.00', $stmt['summary']['open_receivable']);
        $this->assertSame('500.00', $stmt['summary']['credit_limit']);
        $this->assertSame('200.00', $stmt['summary']['available_credit']);

        $srv = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'SRV-CRED-1',
            'name' => 'Advisory Block',
            'product_type' => 'service',
            'sale_price' => 150,
            'cost_price' => 0,
            'tax_rate_percent' => 0,
        ])->assertStatus(201)->json('data');

        // Quote #1 for $150 -> 300 + 150 = 450 <= 500 (Allowed)
        $so1 = $this->withToken($token)->postJson('/api/v1/sales/orders', [
            'contact_id' => $customer['id'],
            'lines' => [['product_id' => $srv['id'], 'quantity' => 1, 'unit_price' => 150]],
        ])->assertStatus(201)->json('data');
        $this->withToken($token)->postJson("/api/v1/sales/orders/{$so1['id']}/confirm")->assertOk();

        // Quote #2 for $250 -> 300 + 250 = 550 > 500 (Blocked with CREDIT_LIMIT_EXCEEDED)
        $so2 = $this->withToken($token)->postJson('/api/v1/sales/orders', [
            'contact_id' => $customer['id'],
            'lines' => [['product_id' => $srv['id'], 'quantity' => 1, 'unit_price' => 250]],
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/sales/orders/{$so2['id']}/confirm")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'CREDIT_LIMIT_EXCEEDED');
    }

    public function test_helpdesk_ticket_escalates_into_engineering_project_task(): void
    {
        $token = $this->adminToken();

        $project = $this->withToken($token)->postJson('/api/v1/projects', [
            'code' => 'ENG-CORE',
            'name' => 'Core Platform Engineering',
            'budget_amount' => 25000,
        ])->assertStatus(201)->json('data');

        $ticket = $this->withToken($token)->postJson('/api/v1/helpdesk/tickets', [
            'subject' => 'Webhook HMAC timeout on burst queue',
            'description' => 'Observed under >5k RPM tenant bursts.',
            'priority' => 'urgent',
        ])->assertStatus(201)->json('data');

        $escalated = $this->withToken($token)->postJson("/api/v1/helpdesk/tickets/{$ticket['id']}/escalate", [
            'project_id' => $project['id'],
        ])->assertStatus(201)->json('data');

        $this->assertSame('in_progress', $escalated['ticket']['stage']);
        $this->assertSame($project['id'], $escalated['project']['id']);
        $this->assertSame("[{$ticket['ticket_number']}] Webhook HMAC timeout on burst queue", $escalated['task']['title']);
        $this->assertSame('urgent', $escalated['task']['priority']);
        $this->assertNotEmpty($escalated['ticket']['comments']);
        $this->assertTrue($escalated['ticket']['comments'][0]['is_internal']);
    }
}

<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase13SubscriptionsBillingTest extends TestCase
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

    public function test_recurring_subscription_mrr_calculation_cycle_billing_and_pause_guard(): void
    {
        $token = $this->adminToken();
        $contacts = $this->withToken($token)->getJson('/api/v1/contacts')->assertOk()->json('data');

        // Monthly $300 + Annual $1200 ($100/mo MRR) => $400 MRR
        $monthly = $this->withToken($token)->postJson('/api/v1/sales/subscriptions', [
            'contact_id' => $contacts[0]['id'],
            'plan_name' => 'Pro Monthly Plan',
            'billing_cycle' => 'monthly',
            'recurring_amount' => 300,
            'tax_rate_percent' => 10,
            'next_billing_date' => '2026-12-01',
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson('/api/v1/sales/subscriptions', [
            'contact_id' => $contacts[0]['id'],
            'plan_name' => 'Enterprise Annual Plan',
            'billing_cycle' => 'annual',
            'recurring_amount' => 1200,
            'tax_rate_percent' => 0,
            'next_billing_date' => '2026-12-01',
        ])->assertStatus(201);

        $overview = $this->withToken($token)->getJson('/api/v1/sales/subscriptions')->assertOk()->json('data');
        $this->assertSame(2, $overview['active_count']);
        $this->assertSame(0, Decimal::comp((string) $overview['mrr'], '400'));

        // Bill next cycle on monthly plan -> creates INV with $330 grand_total ($300 + 10% tax) & advances next_billing_date to 2027-01-01
        $billed = $this->withToken($token)->postJson("/api/v1/sales/subscriptions/{$monthly['id']}/bill")
            ->assertStatus(201)
            ->json('data');

        $this->assertSame(0, Decimal::comp((string) $billed['invoice']['grand_total'], '330'));
        $this->assertSame(1, $billed['subscription']['cycles_billed']);
        $this->assertStringStartsWith('2027-01-01', (string) $billed['subscription']['next_billing_date']);

        // Pausing subscription blocks billing with SUBSCRIPTION_NOT_ACTIVE
        $this->withToken($token)->patchJson("/api/v1/sales/subscriptions/{$monthly['id']}/status", [
            'status' => 'paused',
        ])->assertOk()->assertJsonPath('data.status', 'paused');

        $this->withToken($token)->postJson("/api/v1/sales/subscriptions/{$monthly['id']}/bill")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'SUBSCRIPTION_NOT_ACTIVE');
    }
}

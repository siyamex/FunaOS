<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase9ExpensesAndFleetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    public function test_expense_claim_approval_posts_balanced_journal_and_fleet_logs_maintenance(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        $claim = $this->withToken($token)->postJson('/api/v1/expenses/claims', [
            'category' => 'travel',
            'description' => 'Client site flight',
            'amount' => 450,
        ])->assertStatus(201)->json('data');

        $approved = $this->withToken($token)->postJson("/api/v1/expenses/claims/{$claim['id']}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'posted')
            ->json('data');

        $this->assertNotNull($approved['journal_entry_id']);

        $accounting = $this->withToken($token)->getJson('/api/v1/accounting/overview')->assertOk()->json('data');
        $this->assertTrue($accounting['statements']['trial_balance']['is_balanced']);
        $this->assertSame(0, Decimal::comp($accounting['statements']['profit_and_loss']['expenses'], '450'));

        // Fleet vehicle & maintenance
        $vehicle = $this->withToken($token)->postJson('/api/v1/fleet/vehicles', [
            'plate_number' => 'MV-VAN-01',
            'model_name' => 'Toyota Hiace',
            'odometer_km' => 12000,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/fleet/vehicles/{$vehicle['id']}/maintenance", [
            'service_type' => 'Brake Pads & Oil',
            'cost' => 240,
            'odometer_km' => 12500,
        ])->assertStatus(201);

        $vehicles = $this->withToken($token)->getJson('/api/v1/fleet/vehicles')->assertOk()->json('data');
        $this->assertSame(12500, $vehicles[0]['odometer_km']);
    }
}

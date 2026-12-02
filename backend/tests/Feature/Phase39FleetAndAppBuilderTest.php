<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase39FleetAndAppBuilderTest extends TestCase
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

    public function test_fleet_vehicle_status_retired_guard_and_csv_export(): void
    {
        $token = $this->adminToken();

        $vehicle = $this->withToken($token)->postJson('/api/v1/fleet/vehicles', [
            'plate_number' => 'FLT-3901',
            'model_name' => '=Formula Van',
            'odometer_km' => 12000,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/fleet/vehicles/{$vehicle['id']}/maintenance", [
            'service_type' => 'Brake Pads',
            'cost' => 250,
            'odometer_km' => 12500,
            'post_to_ledger' => false,
        ])->assertStatus(201);

        // Retire vehicle -> blocks new maintenance logs
        $retired = $this->withToken($token)
            ->patchJson("/api/v1/fleet/vehicles/{$vehicle['id']}/status", ['status' => 'retired'])
            ->assertOk()
            ->json('data');

        $this->assertSame('retired', $retired['status']);
        $this->assertSame('250.00', $retired['total_maintenance_cost']);

        $this->withToken($token)->postJson("/api/v1/fleet/vehicles/{$vehicle['id']}/maintenance", [
            'service_type' => 'Oil Change',
            'cost' => 80,
            'odometer_km' => 12600,
        ])->assertStatus(422)->assertJsonPath('error.code', 'VEHICLE_RETIRED');

        $csvResp = $this->withToken($token)->get('/api/v1/fleet/vehicles/export');
        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));
        $csv = $csvResp->streamedContent();
        $this->assertStringContainsString('FLT-3901', $csv);
        $this->assertStringContainsString("'=Formula Van", $csv);
        $this->assertStringContainsString('retired', $csv);
        $this->assertStringContainsString('250.00', $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=fleet.vehicle.status_updated')->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }

    public function test_app_builder_schema_csv_export_and_audit_trail(): void
    {
        $token = $this->adminToken();

        $app = $this->withToken($token)->postJson('/api/v1/app-builder/apps', [
            'name' => 'Safety Permits',
            'fields_schema' => [
                ['name' => 'permit_code', 'label' => 'Permit Code', 'type' => 'text', 'required' => true],
                ['name' => 'active_flag', 'label' => 'Active', 'type' => 'boolean', 'required' => false],
            ],
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/app-builder/apps/{$app['id']}/records", [
            'data' => [
                'permit_code' => '=PRM-3901',
                'active_flag' => true,
            ],
        ])->assertStatus(201);

        $csvResp = $this->withToken($token)->get("/api/v1/app-builder/apps/{$app['id']}/export");
        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));
        $csv = $csvResp->streamedContent();
        $this->assertStringContainsString('"Permit Code"', $csv);
        $this->assertStringContainsString("'=PRM-3901", $csv);
        $this->assertStringContainsString('true', $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=app_builder.records.exported')->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }
}

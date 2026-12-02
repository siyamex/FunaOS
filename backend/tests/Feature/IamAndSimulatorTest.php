<?php

namespace Tests\Feature;

use App\Core\Tenancy\Models\Company;
use App\Models\User;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IamAndSimulatorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    public function test_role_inheritance_overrides_and_permission_simulator(): void
    {
        $adminToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        $analyst = User::query()->where('email', 'analyst@funaos.local')->firstOrFail();
        $mv = Company::query()->withoutGlobalScopes()->where('code', 'ACME-MV')->firstOrFail();

        // Analyst has compliance-auditor (inherits workspace-viewer -> core.dashboard.view, core.companies.view)
        // Does NOT have core.users.create
        $simBefore = $this->withToken($adminToken)
            ->postJson('/api/v1/iam/simulate', [
                'user_id' => $analyst->id,
                'company_id' => $mv->id,
            ])->assertOk();

        $keysBefore = $simBefore->json('data.permission_keys');
        $this->assertContains('core.dashboard.view', $keysBefore);
        $this->assertContains('core.audit.view', $keysBefore);
        $this->assertNotContains('core.users.create', $keysBefore);

        // Apply explicit deny override on core.audit.view and allow override on core.users.view
        $this->withToken($adminToken)
            ->postJson("/api/v1/iam/users/{$analyst->id}/overrides", [
                'permission_key' => 'core.audit.view',
                'effect' => 'deny',
                'company_id' => $mv->id,
                'reason' => 'Temporarily restricted during audit review',
            ])->assertOk();

        $this->withToken($adminToken)
            ->postJson("/api/v1/iam/users/{$analyst->id}/overrides", [
                'permission_key' => 'core.users.view',
                'effect' => 'allow',
                'scope' => 'company',
                'company_id' => $mv->id,
            ])->assertOk();

        $simAfter = $this->withToken($adminToken)
            ->postJson('/api/v1/iam/simulate', [
                'user_id' => $analyst->id,
                'company_id' => $mv->id,
            ])->assertOk();

        $keysAfter = $simAfter->json('data.permission_keys');
        $this->assertNotContains('core.audit.view', $keysAfter);
        $this->assertContains('core.users.view', $keysAfter);

        // Enforce at API boundary too
        $analystToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'analyst@funaos.local',
            'password' => 'Analyst@123456',
        ])->json('data.token');

        $this->withToken($analystToken)
            ->getJson('/api/v1/audit-logs')
            ->assertStatus(403);

        $this->withToken($analystToken)
            ->getJson('/api/v1/iam/users')
            ->assertOk();
    }
}

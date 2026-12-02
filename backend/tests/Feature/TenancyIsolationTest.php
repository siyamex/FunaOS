<?php

namespace Tests\Feature;

use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenancyIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    public function test_user_cannot_access_company_without_membership_or_across_tenants(): void
    {
        $hq = Company::query()->withoutGlobalScopes()->where('code', 'ACME-HQ')->firstOrFail();
        $mv = Company::query()->withoutGlobalScopes()->where('code', 'ACME-MV')->firstOrFail();

        // Analyst only belongs to ACME-MV, not ACME-HQ
        $analystLogin = $this->postJson('/api/v1/auth/login', [
            'email' => 'analyst@funaos.local',
            'password' => 'Analyst@123456',
        ])->assertOk();
        $analystToken = $analystLogin->json('data.token');

        $this->withToken($analystToken)
            ->withHeader('X-Company-Id', $mv->id)
            ->getJson('/api/v1/bootstrap')
            ->assertOk()
            ->assertJsonPath('data.active_company.code', 'ACME-MV');

        $this->withToken($analystToken)
            ->withHeader('X-Company-Id', $hq->id)
            ->getJson('/api/v1/bootstrap')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'COMPANY_ACCESS_DENIED');

        // Foreign tenant company cannot be accessed even by Acme admin
        $otherTenant = Tenant::query()->create([
            'name' => 'Rival Corp',
            'slug' => 'rival-corp',
            'status' => 'active',
        ]);
        $otherCompany = Company::query()->withoutGlobalScopes()->create([
            'tenant_id' => $otherTenant->id,
            'name' => 'Rival HQ',
            'code' => 'RIVAL-HQ',
            'currency_code' => 'USD',
            'locale' => 'en',
            'timezone' => 'UTC',
            'country_code' => 'US',
        ]);

        $adminLogin = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->assertOk();

        $this->withToken($adminLogin->json('data.token'))
            ->withHeader('X-Company-Id', $otherCompany->id)
            ->getJson('/api/v1/bootstrap')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'COMPANY_NOT_FOUND');
    }

    public function test_suspended_tenant_blocks_authenticated_requests(): void
    {
        $adminLogin = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->assertOk();

        $admin = User::query()->where('email', 'admin@funaos.local')->firstOrFail();
        $admin->tenant()->update(['status' => 'suspended']);

        $this->withToken($adminLogin->json('data.token'))
            ->getJson('/api/v1/bootstrap')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'TENANT_INACTIVE');
    }
}

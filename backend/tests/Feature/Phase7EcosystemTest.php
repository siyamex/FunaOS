<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase7EcosystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    public function test_marketplace_package_install_and_saas_tenant_provisioning(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        // 1. Marketplace browse & install localization package
        $listings = $this->withToken($token)->getJson('/api/v1/marketplace')->assertOk()->json('data');
        $this->assertNotEmpty($listings);

        $this->withToken($token)->postJson('/api/v1/marketplace/loc-mv-dhivehi/install')
            ->assertStatus(201)
            ->assertJsonPath('data.listing_slug', 'loc-mv-dhivehi');

        // 2. SaaS Tenant Provisioning
        $provisioned = $this->withToken($token)->postJson('/api/v1/saas/tenants', [
            'tenant_name' => 'Oceanic Resorts Group',
            'company_name' => 'Oceanic Male HQ',
            'company_code' => 'OCEAN-MV',
            'currency_code' => 'MVR',
            'admin_name' => 'Hassan Saeed',
            'admin_email' => 'hassan@oceanic.example',
            'admin_password' => 'Oceanic@12345',
            'plan_code' => 'growth',
        ])->assertStatus(201)->json('data');

        $this->assertSame('growth', $provisioned['subscription']['plan_code']);

        // Newly provisioned tenant admin can immediately authenticate
        $this->app->make('auth')->forgetGuards();
        $this->postJson('/api/v1/auth/login', [
            'email' => 'hassan@oceanic.example',
            'password' => 'Oceanic@12345',
        ])->assertOk();
    }
}

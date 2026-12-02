<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchAndSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    public function test_universal_search_respects_user_permissions(): void
    {
        $adminToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        $analystToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'analyst@funaos.local',
            'password' => 'Analyst@123456',
        ])->json('data.token');

        // Admin can search and find Amina Rasheed
        $adminResults = $this->withToken($adminToken)
            ->getJson('/api/v1/search?q=Amina')
            ->assertOk()
            ->json('data');
        $this->assertNotEmpty(array_filter($adminResults, fn ($r) => $r['type'] === 'user'));

        // Analyst does not have core.users.view -> must not receive user records
        $analystResults = $this->withToken($analystToken)
            ->getJson('/api/v1/search?q=Amina')
            ->assertOk()
            ->json('data');
        $this->assertEmpty(array_filter($analystResults, fn ($r) => $r['type'] === 'user'));
    }

    public function test_encrypted_settings_never_return_plaintext_secrets(): void
    {
        $adminToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        $this->withToken($adminToken)->putJson('/api/v1/settings', [
            'group' => 'integrations',
            'key' => 'smtp_password',
            'value' => 'super-secret-smtp-key',
            'scope' => 'tenant',
            'encrypt' => true,
        ])->assertOk();

        $list = $this->withToken($adminToken)->getJson('/api/v1/settings')->assertOk()->json('data');
        $smtp = collect($list)->firstWhere('key', 'smtp_password');

        $this->assertNotNull($smtp);
        $this->assertSame('[ENCRYPTED]', $smtp['value']);
    }
}

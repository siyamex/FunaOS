<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase47MarketplaceAndSettingsTest extends TestCase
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

    public function test_marketplace_uninstall_and_catalog_csv_export(): void
    {
        $token = $this->adminToken();

        $this->withToken($token)->postJson('/api/v1/marketplace/loc-mv-dhivehi/install')
            ->assertStatus(201)
            ->assertJsonPath('data.listing_slug', 'loc-mv-dhivehi');

        $csvInstalled = $this->withToken($token)->get('/api/v1/marketplace/export');
        $csvInstalled->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvInstalled->headers->get('content-type'));

        $body = $csvInstalled->streamedContent();
        $this->assertStringContainsString('License Status', $body);
        $this->assertStringContainsString('loc-mv-dhivehi', $body);
        $this->assertStringContainsString('active', $body);

        $this->withToken($token)->postJson('/api/v1/marketplace/loc-mv-dhivehi/uninstall')
            ->assertOk()
            ->assertJsonPath('data.uninstalled', true);

        // Uninstalling a package that is no longer installed returns 422
        $this->withToken($token)->postJson('/api/v1/marketplace/loc-mv-dhivehi/uninstall')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'PACKAGE_NOT_INSTALLED');

        $uninstAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=marketplace.package.uninstalled')
            ->assertOk()->json('data');
        $this->assertNotEmpty($uninstAudit['items'] ?? $uninstAudit);

        $expAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=marketplace.catalog.exported')
            ->assertOk()->json('data');
        $this->assertNotEmpty($expAudit['items'] ?? $expAudit);
    }

    public function test_effective_settings_csv_export_masks_secrets_and_sanitizes_formulas(): void
    {
        $token = $this->adminToken();

        $this->withToken($token)->putJson('/api/v1/settings', [
            'group' => 'billing',
            'key' => 'custom_prefix',
            'value' => '=SUM(A1) INV-',
            'scope' => 'company',
            'encrypt' => false,
        ])->assertOk();

        $this->withToken($token)->putJson('/api/v1/settings', [
            'group' => 'integrations',
            'key' => 'secret_webhook_token',
            'value' => 'super-secret-plain-value-47',
            'scope' => 'tenant',
            'encrypt' => true,
        ])->assertOk();

        $res = $this->withToken($token)->get('/api/v1/settings/export');
        $res->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('content-type'));

        $csv = $res->streamedContent();
        $this->assertStringContainsString('Effective Value', $csv);
        $this->assertStringContainsString("'=SUM(A1) INV-", $csv);
        $this->assertStringContainsString('[ENCRYPTED]', $csv);
        $this->assertStringNotContainsString('super-secret-plain-value-47', $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=settings.exported')
            ->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }
}

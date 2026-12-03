<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase49WebsiteAndReportsAuditTest extends TestCase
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

    public function test_website_cms_content_csv_export_and_reports_save_export_audit_logs(): void
    {
        $token = $this->adminToken();

        // 1. Website CMS export CSV across pages and posts
        $this->withToken($token)->postJson('/api/v1/website/pages', [
            'title' => '=SUM(A1) Store Home',
            'sections' => [['id' => 'h1', 'type' => 'hero', 'heading' => 'Welcome']],
        ])->assertStatus(201);

        $this->withToken($token)->postJson('/api/v1/website/posts', [
            'title' => 'Release Highlights',
            'body' => 'Apple Liquid Glass release',
            'publish' => true,
        ])->assertStatus(201);

        $webRes = $this->withToken($token)->get('/api/v1/website/export');
        $webRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $webRes->headers->get('content-type'));

        $webCsv = $webRes->streamedContent();
        $this->assertStringContainsString('Kind,Slug,Title', $webCsv);
        $this->assertStringContainsString("'=SUM(A1) Store Home", $webCsv);
        $this->assertStringContainsString('Release Highlights', $webCsv);

        $webAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=website.content.exported')
            ->assertOk()->json('data');
        $this->assertNotEmpty($webAudit['items'] ?? $webAudit);

        // 2. BI Reports save & export CSV audit logs
        $this->withToken($token)->postJson('/api/v1/reports', [
            'name' => 'Quarterly Stock Audit',
            'data_source' => 'stock_quants',
            'config' => [],
        ])->assertStatus(201);

        $repRes = $this->withToken($token)->post('/api/v1/reports/export', [
            'data_source' => 'stock_quants',
            'config' => [],
        ]);
        $repRes->assertOk();

        $savedAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=reports.saved')
            ->assertOk()->json('data');
        $this->assertNotEmpty($savedAudit['items'] ?? $savedAudit);

        $expAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=reports.exported')
            ->assertOk()->json('data');
        $this->assertNotEmpty($expAudit['items'] ?? $expAudit);
    }
}

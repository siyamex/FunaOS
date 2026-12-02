<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase44DocumentsAndWebhooksTest extends TestCase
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

    public function test_documents_index_csv_export_respects_filters_and_sanitizes_formulas(): void
    {
        $token = $this->adminToken();

        $draft = $this->withToken($token)->postJson('/api/v1/documents', [
            'title' => 'Draft Handbook',
            'folder' => 'HR',
            'doc_type' => 'wiki',
            'content' => 'Onboarding draft',
        ])->assertStatus(201)->json('data');

        $approved = $this->withToken($token)->postJson('/api/v1/documents', [
            'title' => '=SUM(A1) Security Policy',
            'folder' => 'Security',
            'doc_type' => 'policy',
            'content' => 'Strict key rotation policy',
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->patchJson("/api/v1/documents/{$approved['id']}", [
            'status' => 'approved',
        ])->assertOk()->assertJsonPath('data.status', 'approved');

        $res = $this->withToken($token)->get('/api/v1/documents/export?status=approved');
        $res->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('content-type'));

        $csv = $res->streamedContent();
        $this->assertStringContainsString('Doc Type', $csv);
        $this->assertStringContainsString("'=SUM(A1) Security Policy", $csv);
        $this->assertStringNotContainsString($draft['title'], $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=documents.exported')
            ->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }

    public function test_webhooks_secret_rotation_updates_hmac_signature_and_exports_csv(): void
    {
        Http::fake([
            'https://hooks.example.test/*' => Http::response(['ok' => true], 200),
        ]);

        $token = $this->adminToken();
        $this->withToken($token)->postJson('/api/v1/modules/webhooks/install')->assertOk();

        $ep = $this->withToken($token)->postJson('/api/v1/webhooks', [
            'name' => '=HYPERLINK("bad") Warehouse Sink',
            'url' => 'https://hooks.example.test/events',
            'events' => ['invoice.posted', 'stock.adjusted'],
            'secret' => 'initial-signing-secret-123',
        ])->assertStatus(201)->json('data');

        // Rotate signing secret and verify response excludes encrypted column directly while returning new one-time secret
        $rotated = $this->withToken($token)->postJson("/api/v1/webhooks/{$ep['id']}/rotate-secret", [
            'secret' => 'rotated-secret-value-9999',
        ])->assertOk()->json('data');

        $this->assertSame('rotated-secret-value-9999', $rotated['signing_secret']);
        $this->assertArrayNotHasKey('secret_encrypted', $rotated['endpoint']);

        // Test ping signs with the newly rotated secret
        $ping = $this->withToken($token)->postJson("/api/v1/webhooks/{$ep['id']}/test")
            ->assertOk()->json('data');
        $this->assertTrue($ping['delivered']);

        Http::assertSent(function ($request) {
            $expected = 'sha256=' . hash_hmac('sha256', $request->body(), 'rotated-secret-value-9999');

            return $request->header('X-FunaOS-Signature')[0] === $expected;
        });

        // CSV export neutralizes formula & lists HTTP 200 status
        $csvRes = $this->withToken($token)->get('/api/v1/webhooks/export');
        $csvRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('content-type'));

        $csv = $csvRes->streamedContent();
        $this->assertStringContainsString('Last HTTP Status', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('invoice.posted, stock.adjusted', $csv);

        $rotAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=webhooks.endpoint.secret_rotated')
            ->assertOk()->json('data');
        $this->assertNotEmpty($rotAudit['items'] ?? $rotAudit);

        $expAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=webhooks.exported')
            ->assertOk()->json('data');
        $this->assertNotEmpty($expAudit['items'] ?? $expAudit);
    }
}

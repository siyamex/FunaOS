<?php

namespace Tests\Feature;

use App\Core\Search\MeilisearchClient;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ObservabilityAndConfigTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    public function test_w3c_traceparent_and_request_id_headers_are_emitted_and_otlp_exports_when_configured(): void
    {
        $incomingTraceId = '4bf92f3577b34da6a3ce929d0e0e4736';
        $response = $this->withHeaders([
            'traceparent' => "00-{$incomingTraceId}-00f067aa0ba902b7-01",
            'X-Request-Id' => 'req-trace-check-01',
        ])->getJson('/api/v1/health');

        $response->assertOk()
            ->assertHeader('X-Request-Id', 'req-trace-check-01');

        $this->assertStringStartsWith("00-{$incomingTraceId}-", (string) $response->headers->get('traceparent'));
        $this->assertNotEmpty($response->headers->get('X-Response-Time-Ms'));

        // Verify optional OTLP JSON export
        config()->set('services.opentelemetry.endpoint', 'http://otel-collector.test:4318');
        Http::fake(['http://otel-collector.test:4318/v1/traces' => Http::response(['partialSuccess' => []], 200)]);

        $this->getJson('/api/v1/health')->assertOk();

        Http::assertSent(fn ($req) => str_contains($req->url(), '/v1/traces') && isset($req['resourceSpans']));
    }

    public function test_system_health_and_meilisearch_adapter(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->assertOk()->json('data.token');

        config()->set('services.meilisearch.host', 'http://meili.test:7700');
        config()->set('services.meilisearch.key', 'master-secret');

        $this->withToken($token)->getJson('/api/v1/system/health')
            ->assertOk()
            ->assertJsonPath('data.checks.search.driver', 'meilisearch')
            ->assertJsonPath('data.checks.observability.trace_context', 'w3c_traceparent');

        Http::fake([
            'http://meili.test:7700/indexes/invoices/documents' => Http::response(['taskUid' => 1], 202),
            'http://meili.test:7700/indexes/invoices/search' => Http::response([
                'hits' => [['id' => 'inv-1', 'invoice_number' => 'INV-0001']],
            ], 200),
        ]);

        /** @var MeilisearchClient $meili */
        $meili = app(MeilisearchClient::class);
        $this->assertTrue($meili->isConfigured());
        $this->assertTrue($meili->indexDocument('invoices', ['id' => 'inv-1', 'tenant_id' => 't-1']));

        $hits = $meili->searchIndex('invoices', 'INV', 't-1');
        $this->assertCount(1, $hits);
        $this->assertSame('INV-0001', $hits[0]['invoice_number']);
    }
}

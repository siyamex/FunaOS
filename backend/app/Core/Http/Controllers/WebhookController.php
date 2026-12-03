<?php

namespace App\Core\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Modules\Webhooks\Models\WebhookDelivery;
use App\Core\Modules\Webhooks\Models\WebhookEndpoint;
use App\Core\Shared\CsvExport;
use App\Core\Shared\DomainEventDispatcher;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WebhookController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly AuditLogService $audit,
    ) {}

    public function index(): JsonResponse
    {
        $this->ensureEnabled();

        return response()->json([
            'data' => WebhookEndpoint::query()->orderBy('name')->get(),
        ]);
    }

    public function deliveries(Request $request): JsonResponse
    {
        $this->ensureEnabled();

        $query = WebhookDelivery::query()->with('endpoint:id,name,url')->orderByDesc('delivered_at')->orderByDesc('created_at');
        if ($endpointId = $request->query('endpoint_id')) {
            $query->where('webhook_endpoint_id', $endpointId);
        }

        return response()->json([
            'data' => $query->limit(50)->get(),
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $this->ensureEnabled();

        $endpoints = WebhookEndpoint::query()->orderBy('name')->get();
        $rows = $endpoints->map(fn (WebhookEndpoint $ep) => [
            $ep->name,
            $ep->url,
            implode(', ', $ep->events ?? []),
            $ep->is_active ? 'active' : 'paused',
            $ep->last_status_code ? (string) $ep->last_status_code : '',
            $ep->last_triggered_at?->toIso8601String() ?? '',
        ])->all();

        $this->audit->record(
            event: 'webhooks.exported',
            auditableType: 'webhook_endpoint',
            auditableId: $this->context->companyId(),
            newValues: ['row_count' => count($rows)],
            actor: $request->user(),
            request: $request,
        );

        return CsvExport::streamDownload(
            'webhooks-'.now()->format('Y-m-d').'.csv',
            ['Name', 'URL', 'Events', 'Status', 'Last HTTP Status', 'Last Triggered At'],
            $rows,
        );
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureEnabled();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'url' => ['required', 'url', 'max:500'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['string', 'max:120'],
            'secret' => ['nullable', 'string', 'min:12'],
        ]);

        $this->assertSafeWebhookUrl($data['url']);

        $endpoint = WebhookEndpoint::query()->create([
            'tenant_id' => $this->context->tenantId(),
            'company_id' => $this->context->companyId(),
            'name' => $data['name'],
            'url' => $data['url'],
            'events' => $data['events'],
            'secret_encrypted' => $data['secret'] ?? Str::random(32),
            'is_active' => true,
        ]);

        $this->audit->record(
            event: 'webhooks.endpoint.created',
            auditableType: 'webhook_endpoint',
            auditableId: $endpoint->id,
            newValues: ['name' => $endpoint->name, 'url' => $endpoint->url, 'events' => $endpoint->events],
            actor: $request->user(),
            request: $request,
        );

        return response()->json(['data' => $endpoint], 201);
    }

    public function toggle(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();

        $endpoint = WebhookEndpoint::query()->findOrFail($id);
        $endpoint->update(['is_active' => ! $endpoint->is_active]);

        $this->audit->record(
            event: 'webhooks.endpoint.toggled',
            auditableType: 'webhook_endpoint',
            auditableId: $endpoint->id,
            newValues: ['is_active' => $endpoint->is_active],
            actor: $request->user(),
            request: $request,
        );

        return response()->json(['data' => $endpoint]);
    }

    public function rotateSecret(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();

        $data = $request->validate([
            'secret' => ['nullable', 'string', 'min:12'],
        ]);

        $endpoint = WebhookEndpoint::query()->findOrFail($id);
        $newSecret = $data['secret'] ?? Str::random(32);
        $endpoint->update(['secret_encrypted' => $newSecret]);

        $this->audit->record(
            event: 'webhooks.endpoint.secret_rotated',
            auditableType: 'webhook_endpoint',
            auditableId: $endpoint->id,
            newValues: ['rotated' => true],
            actor: $request->user(),
            request: $request,
        );

        return response()->json([
            'data' => [
                'endpoint' => $endpoint->fresh(),
                'signing_secret' => $newSecret,
            ],
        ]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();

        $endpoint = WebhookEndpoint::query()->findOrFail($id);
        $endpoint->delete();

        $this->audit->record(
            event: 'webhooks.endpoint.deleted',
            auditableType: 'webhook_endpoint',
            auditableId: $id,
            actor: $request->user(),
            request: $request,
        );

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function testPing(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $endpoint = WebhookEndpoint::query()->findOrFail($id);
        $this->assertSafeWebhookUrl($endpoint->url);

        $body = (string) json_encode([
            'event' => 'webhooks.ping',
            'endpoint_id' => $endpoint->id,
            'timestamp' => now()->toIso8601String(),
        ]);

        $signature = hash_hmac('sha256', $body, (string) $endpoint->secret_encrypted);
        $statusCode = 0;

        try {
            $resp = Http::timeout(5)
                ->withHeaders([
                    'X-FunaOS-Event' => 'webhooks.ping',
                    'X-FunaOS-Signature' => "sha256={$signature}",
                    'Content-Type' => 'application/json',
                ])
                ->withBody($body, 'application/json')
                ->post($endpoint->url);
            $statusCode = $resp->status();
            WebhookDelivery::query()->create([
                'tenant_id' => $endpoint->tenant_id,
                'company_id' => $endpoint->company_id,
                'webhook_endpoint_id' => $endpoint->id,
                'event_name' => 'webhooks.ping',
                'payload' => json_decode($body, true),
                'status_code' => $statusCode,
                'delivered' => $statusCode >= 200 && $statusCode < 300,
                'response_excerpt' => mb_substr($resp->body(), 0, 500),
                'delivered_at' => now(),
            ]);
        } catch (\Throwable $e) {
            WebhookDelivery::query()->create([
                'tenant_id' => $endpoint->tenant_id,
                'company_id' => $endpoint->company_id,
                'webhook_endpoint_id' => $endpoint->id,
                'event_name' => 'webhooks.ping',
                'payload' => json_decode($body, true),
                'status_code' => 0,
                'delivered' => false,
                'error_message' => $e->getMessage(),
                'delivered_at' => now(),
            ]);

            throw new DomainException(
                'Webhook delivery failed: '.$e->getMessage(),
                'WEBHOOK_DELIVERY_FAILED',
                502,
            );
        }

        $endpoint->update([
            'last_triggered_at' => now(),
            'last_status_code' => $statusCode,
        ]);

        $this->audit->record(
            event: 'webhooks.endpoint.tested',
            auditableType: 'webhook_endpoint',
            auditableId: $endpoint->id,
            newValues: ['status_code' => $statusCode],
            actor: $request->user(),
            request: $request,
        );

        return response()->json([
            'data' => [
                'endpoint' => $endpoint->fresh(),
                'status_code' => $statusCode,
                'delivered' => $statusCode >= 200 && $statusCode < 300,
                'signature' => "sha256={$signature}",
            ],
        ]);
    }

    private function assertSafeWebhookUrl(string $url): void
    {
        if (! DomainEventDispatcher::isSafeUrl($url)) {
            throw new DomainException('Private, loopback, or invalid webhook target URLs are blocked.', 'UNSAFE_WEBHOOK_URL', 422);
        }
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'webhooks')) {
            throw new DomainException('The Webhooks module is not enabled for this tenant.', 'MODULE_DISABLED', 403);
        }
    }
}

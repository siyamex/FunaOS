<?php

namespace App\Core\Shared;

use App\Core\Modules\Webhooks\Models\WebhookDelivery;
use App\Core\Modules\Webhooks\Models\WebhookEndpoint;
use App\Core\Tenancy\Models\Company;
use App\Models\User;
use App\Modules\Workflow\Models\Workflow;
use App\Modules\Workflow\Services\WorkflowEngineService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Lightweight synchronous domain event bus connecting business mutations
 * to published Workflows and active outbound WebhookEndpoints.
 */
final class DomainEventDispatcher
{
    public function __construct(private readonly WorkflowEngineService $workflows) {}

    public function dispatch(string $eventName, array $payload, Company $company, ?User $actor = null): void
    {
        $enriched = array_merge($payload, [
            'event' => $eventName,
            'company_id' => $company->id,
            'tenant_id' => $company->tenant_id,
            'timestamp' => now()->toIso8601String(),
        ]);

        // 1. Execute matching published workflows
        if ($actor !== null) {
            $matchingWorkflows = Workflow::query()
                ->withoutGlobalScopes()
                ->where('tenant_id', $company->tenant_id)
                ->where('company_id', $company->id)
                ->where('trigger_event', $eventName)
                ->where('is_published', true)
                ->get();

            foreach ($matchingWorkflows as $wf) {
                try {
                    $idemKey = $eventName.':'.($payload['id'] ?? Str::uuid()->toString());
                    $this->workflows->execute($wf, $enriched, $actor, false, $idemKey);
                } catch (\Throwable) {
                    // Preserve domain mutation integrity if downstream automation fails.
                }
            }
        }

        // 2. Deliver to matching active webhook endpoints
        $endpoints = WebhookEndpoint::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $company->tenant_id)
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->get()
            ->filter(function (WebhookEndpoint $ep) use ($eventName) {
                $events = is_array($ep->events) ? $ep->events : [];

                return in_array('*', $events, true) || in_array($eventName, $events, true);
            });

        foreach ($endpoints as $endpoint) {
            $this->deliverWebhook($endpoint, $eventName, $enriched);
        }
    }

    public function deliverWebhook(WebhookEndpoint $endpoint, string $eventName, array $payload): WebhookDelivery
    {
        $body = (string) json_encode($payload);
        $signature = hash_hmac('sha256', $body, (string) $endpoint->secret_encrypted);
        $statusCode = 0;
        $delivered = false;
        $excerpt = null;
        $error = null;

        if (! self::isSafeUrl($endpoint->url)) {
            $error = 'Blocked unsafe or private webhook target URL.';
        } else {
            try {
                $resp = Http::timeout(4)
                    ->withHeaders([
                        'X-FunaOS-Event' => $eventName,
                        'X-FunaOS-Signature' => "sha256={$signature}",
                        'Content-Type' => 'application/json',
                    ])
                    ->withBody($body, 'application/json')
                    ->post($endpoint->url);

                $statusCode = $resp->status();
                $delivered = $statusCode >= 200 && $statusCode < 300;
                $excerpt = mb_substr($resp->body(), 0, 500);
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }

        $endpoint->update([
            'last_triggered_at' => now(),
            'last_status_code' => $statusCode,
        ]);

        return WebhookDelivery::query()->create([
            'tenant_id' => $endpoint->tenant_id,
            'company_id' => $endpoint->company_id,
            'webhook_endpoint_id' => $endpoint->id,
            'event_name' => $eventName,
            'payload' => $payload,
            'status_code' => $statusCode,
            'delivered' => $delivered,
            'response_excerpt' => $excerpt,
            'error_message' => $error,
            'delivered_at' => now(),
        ]);
    }

    public static function isSafeUrl(string $url): bool
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        if (in_array($host, ['localhost', 'ip6-localhost'], true) || str_ends_with($host, '.internal')) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }
}

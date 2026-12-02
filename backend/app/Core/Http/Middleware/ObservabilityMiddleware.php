<?php

namespace App\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Propagates W3C Trace Context (traceparent) and X-Request-Id headers,
 * records response latency, and optionally ships OTLP JSON spans.
 */
class ObservabilityMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $startedNs = hrtime(true);

        $incomingRequestId = (string) $request->header('X-Request-Id', '');
        $requestId = preg_match('/^[a-zA-Z0-9\-_]{8,64}$/', $incomingRequestId) === 1
            ? $incomingRequestId
            : (string) Str::uuid();

        $traceId = bin2hex(random_bytes(16));
        $incomingTraceparent = (string) $request->header('traceparent', '');
        if (preg_match('/^00-([a-f0-9]{32})-[a-f0-9]{16}-[a-f0-9]{2}$/', $incomingTraceparent, $m) === 1) {
            $traceId = $m[1];
        }
        $spanId = bin2hex(random_bytes(8));
        $traceparent = "00-{$traceId}-{$spanId}-01";

        $request->attributes->set('request_id', $requestId);
        $request->attributes->set('trace_id', $traceId);
        $request->attributes->set('span_id', $spanId);

        /** @var Response $response */
        $response = $next($request);

        $endedNs = hrtime(true);
        $durationMs = round(($endedNs - $startedNs) / 1_000_000, 2);

        $response->headers->set('X-Request-Id', $requestId);
        $response->headers->set('traceparent', $traceparent);
        $response->headers->set('X-Response-Time-Ms', (string) $durationMs);

        $otlpEndpoint = config('services.opentelemetry.endpoint');
        if (filled($otlpEndpoint)) {
            $this->exportOtlpSpan(
                endpoint: (string) $otlpEndpoint,
                traceId: $traceId,
                spanId: $spanId,
                request: $request,
                statusCode: $response->getStatusCode(),
                startedNs: $startedNs,
                endedNs: $endedNs,
            );
        }

        return $response;
    }

    private function exportOtlpSpan(
        string $endpoint,
        string $traceId,
        string $spanId,
        Request $request,
        int $statusCode,
        int $startedNs,
        int $endedNs,
    ): void {
        try {
            $nowNs = (int) (microtime(true) * 1_000_000_000);
            $startUnixNs = max(0, $nowNs - ($endedNs - $startedNs));

            Http::timeout(1)->post(rtrim($endpoint, '/') . '/v1/traces', [
                'resourceSpans' => [[
                    'resource' => [
                        'attributes' => [
                            ['key' => 'service.name', 'value' => ['stringValue' => (string) config('services.opentelemetry.service_name', 'funaos-backend')]],
                        ],
                    ],
                    'scopeSpans' => [[
                        'spans' => [[
                            'traceId' => $traceId,
                            'spanId' => $spanId,
                            'name' => $request->method() . ' ' . $request->path(),
                            'kind' => 2,
                            'startTimeUnixNano' => (string) $startUnixNs,
                            'endTimeUnixNano' => (string) $nowNs,
                            'attributes' => [
                                ['key' => 'http.method', 'value' => ['stringValue' => $request->method()]],
                                ['key' => 'http.target', 'value' => ['stringValue' => '/' . ltrim($request->path(), '/')]],
                                ['key' => 'http.status_code', 'value' => ['intValue' => $statusCode]],
                            ],
                        ]],
                    ]],
                ]],
            ]);
        } catch (\Throwable) {
            // Telemetry export must never interrupt business transactions.
        }
    }
}

<?php

namespace App\Core\Health;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class SystemHealthService
{
    public function check(): array
    {
        $dbOk = true;
        $dbError = null;
        try {
            DB::select('SELECT 1');
        } catch (\Throwable $e) {
            $dbOk = false;
            $dbError = $e->getMessage();
        }

        $cacheOk = true;
        try {
            Cache::put('funaos_health_probe', 'ok', 10);
            $cacheOk = Cache::get('funaos_health_probe') === 'ok';
        } catch (\Throwable) {
            $cacheOk = false;
        }

        $storageWritable = is_writable(storage_path());

        return [
            'overall' => ($dbOk && $cacheOk && $storageWritable) ? 'healthy' : 'degraded',
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'environment' => app()->environment(),
            'checks' => [
                'database' => [
                    'status' => $dbOk ? 'healthy' : 'unhealthy',
                    'driver' => config('database.default'),
                    'error' => $dbError,
                ],
                'cache' => [
                    'status' => $cacheOk ? 'healthy' : 'unhealthy',
                    'driver' => config('cache.default'),
                ],
                'queue' => [
                    'status' => 'configured',
                    'driver' => config('queue.default'),
                ],
                'storage' => [
                    'status' => $storageWritable ? 'healthy' : 'unhealthy',
                    'path' => storage_path(),
                ],
                'search' => [
                    'status' => filled(config('services.meilisearch.host')) ? 'meilisearch_configured' : 'database_fallback',
                    'driver' => filled(config('services.meilisearch.host')) ? 'meilisearch' : 'eloquent',
                ],
                'observability' => [
                    'status' => 'active',
                    'trace_context' => 'w3c_traceparent',
                    'otlp_exporter' => filled(config('services.opentelemetry.endpoint')) ? 'enabled' : 'headers_only',
                ],
            ],
            'checked_at' => now()->toIso8601String(),
        ];
    }
}

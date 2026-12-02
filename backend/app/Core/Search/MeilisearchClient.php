<?php

namespace App\Core\Search;

use Illuminate\Support\Facades\Http;

/**
 * Optional Meilisearch HTTP client adapter.
 * Falls back cleanly to database/Eloquent providers when MEILISEARCH_HOST is unset or unreachable.
 */
final class MeilisearchClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.meilisearch.host'));
    }

    public function indexDocument(string $index, array $document): bool
    {
        $host = config('services.meilisearch.host');
        if (blank($host)) {
            return false;
        }

        try {
            $req = Http::timeout(2);
            if (filled(config('services.meilisearch.key'))) {
                $req = $req->withToken((string) config('services.meilisearch.key'));
            }
            $resp = $req->post(rtrim((string) $host, '/') . "/indexes/{$index}/documents", [$document]);

            return $resp->successful();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    public function searchIndex(string $index, string $query, string $tenantId, int $limit = 10): ?array
    {
        $host = config('services.meilisearch.host');
        if (blank($host)) {
            return null;
        }

        try {
            $req = Http::timeout(2);
            if (filled(config('services.meilisearch.key'))) {
                $req = $req->withToken((string) config('services.meilisearch.key'));
            }
            $resp = $req->post(rtrim((string) $host, '/') . "/indexes/{$index}/search", [
                'q' => $query,
                'limit' => $limit,
                'filter' => 'tenant_id = "' . addslashes($tenantId) . '"',
            ]);

            if (! $resp->successful()) {
                return null;
            }

            $hits = $resp->json('hits');

            return is_array($hits) ? $hits : null;
        } catch (\Throwable) {
            return null;
        }
    }
}

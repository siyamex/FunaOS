<?php

namespace App\Core\Search;

use App\Core\ModuleEngine\Contracts\SearchProviderInterface;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Tenancy\Models\Company;
use App\Models\User;

final class SearchRegistry
{
    public function __construct(private readonly ModuleRegistry $moduleRegistry)
    {
    }

    /**
     * @return list<array{id: string, type: string, title: string, subtitle: string, url: string, module: string, badge: string}>
     */
    public function search(string $query, User $user, ?Company $company, int $limit = 20): array
    {
        $trimmed = trim($query);
        if ($trimmed === '') {
            return [];
        }

        $results = [];
        $providerClasses = $this->moduleRegistry->enabledSearchProvidersForTenant($user->tenant_id);

        foreach ($providerClasses as $providerClass) {
            if (! class_exists($providerClass)) {
                continue;
            }
            $provider = app($providerClass);
            if (! $provider instanceof SearchProviderInterface) {
                continue;
            }
            foreach ($provider->search($trimmed, $user, $company, $limit) as $item) {
                $results[] = $item;
            }
        }

        return array_slice($results, 0, $limit);
    }
}

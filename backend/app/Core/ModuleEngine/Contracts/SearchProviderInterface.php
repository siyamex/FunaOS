<?php

namespace App\Core\ModuleEngine\Contracts;

use App\Core\Tenancy\Models\Company;
use App\Models\User;

interface SearchProviderInterface
{
    public function moduleSlug(): string;

    /**
     * @return list<array{id: string, type: string, title: string, subtitle: string, url: string, module: string, badge: string}>
     */
    public function search(string $query, User $user, ?Company $company, int $limit = 10): array;
}

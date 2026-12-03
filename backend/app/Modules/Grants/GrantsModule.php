<?php

namespace App\Modules\Grants;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class GrantsModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'grants';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'grants',
            name: 'NGO Grants & Fund Accounting',
            version: '1.0.0',
            category: 'Industry Verticals',
            description: 'Donor awards, restricted fund tracking, and deterministic grant disbursements for NGOs & public sector.',
            icon: 'landmark',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('grants.funds.view', 'grants', 'view', 'View donor grants and fund utilization balances'),
                new PermissionDefinition('grants.funds.manage', 'grants', 'manage', 'Create grant programs and record compliant disbursements'),
            ],
            navigation: [
                new NavigationItem('grants', 'Grants & Donors', '/grants', 'landmark', 'Verticals', 'grants.funds.view', 93),
            ],
        );
    }

    public function onInstall(Tenant $tenant): void {}

    public function onEnable(Tenant $tenant): void {}

    public function onDisable(Tenant $tenant): void {}

    public function onUninstall(Tenant $tenant, string $policy): array
    {
        return [];
    }
}

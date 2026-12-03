<?php

namespace App\Modules\Reports;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class ReportsModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'reports';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'reports',
            name: 'BI & Report Builder',
            version: '1.0.0',
            category: 'Analytics',
            description: 'Cross-module declarative report builder with grouping, BCmath aggregations, saved definitions, and permission checks.',
            icon: 'bar-chart-3',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('reports.builder.view', 'reports', 'view', 'Run and view saved business reports'),
                new PermissionDefinition('reports.builder.manage', 'reports', 'manage', 'Create and save custom cross-module reports'),
            ],
            navigation: [
                new NavigationItem('reports', 'BI Reports', '/reports', 'scroll-text', 'Intelligence', 'reports.builder.view', 68),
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

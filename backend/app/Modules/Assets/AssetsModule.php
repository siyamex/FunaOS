<?php

namespace App\Modules\Assets;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class AssetsModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'assets';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'assets',
            name: 'Enterprise Asset & Facility',
            version: '1.0.0',
            category: 'Operations',
            description: 'IT, machinery, and facility asset registry with custodian assignment, condition tracking, and service schedules.',
            icon: 'cpu',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('assets.registry.view', 'assets', 'view', 'View enterprise assets and maintenance dates'),
                new PermissionDefinition('assets.registry.manage', 'assets', 'manage', 'Register, assign, and update asset condition'),
            ],
            navigation: [
                new NavigationItem('assets', 'Enterprise Assets', '/assets', 'blocks', 'Operations', 'assets.registry.view', 64),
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

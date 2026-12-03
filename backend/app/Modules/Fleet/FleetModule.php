<?php

namespace App\Modules\Fleet;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class FleetModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'fleet';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'fleet',
            name: 'Fleet & Vehicle Maintenance',
            version: '1.0.0',
            category: 'Operations',
            description: 'Company vehicles, odometer tracking, preventive service logs, and maintenance cost history.',
            icon: 'truck',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('fleet.vehicles.view', 'fleet', 'view', 'View fleet vehicles and maintenance logs'),
                new PermissionDefinition('fleet.vehicles.manage', 'fleet', 'manage', 'Register vehicles and log maintenance services'),
            ],
            navigation: [
                new NavigationItem('fleet', 'Fleet', '/fleet', 'blocks', 'Operations', 'fleet.vehicles.view', 63),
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

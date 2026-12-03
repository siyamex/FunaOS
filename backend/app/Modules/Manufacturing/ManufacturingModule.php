<?php

namespace App\Modules\Manufacturing;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class ManufacturingModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'manufacturing';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'manufacturing',
            name: 'Manufacturing & MRP',
            version: '1.0.0',
            category: 'Supply Chain',
            description: 'Bills of materials (BOM), work centers, manufacturing orders, raw material consumption, and finished goods output.',
            icon: 'factory',
            isCore: false,
            dependencies: ['products', 'inventory'],
            permissions: [
                new PermissionDefinition('manufacturing.orders.view', 'manufacturing', 'view', 'View BOMs, work centers, and manufacturing orders'),
                new PermissionDefinition('manufacturing.orders.manage', 'manufacturing', 'manage', 'Create BOMs and execute manufacturing production runs'),
            ],
            navigation: [
                new NavigationItem('manufacturing', 'Manufacturing', '/manufacturing', 'blocks', 'Supply Chain', 'manufacturing.orders.view', 48),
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

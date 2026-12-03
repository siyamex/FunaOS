<?php

namespace App\Modules\Inventory;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class InventoryModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'inventory';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'inventory',
            name: 'Inventory & Warehouses',
            version: '1.0.0',
            category: 'Supply Chain',
            description: 'Multi-warehouse stock locations, lot/serial tracking, stock reservations, moves, adjustments, and reorder alerts.',
            icon: 'warehouse',
            isCore: false,
            dependencies: ['products'],
            permissions: [
                new PermissionDefinition('inventory.stock.view', 'inventory', 'view', 'View warehouses, stock levels, and move history'),
                new PermissionDefinition('inventory.stock.manage', 'inventory', 'manage', 'Adjust, transfer, receive, and deliver stock'),
            ],
            navigation: [
                new NavigationItem('inventory', 'Inventory', '/inventory', 'blocks', 'Supply Chain', 'inventory.stock.view', 45),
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

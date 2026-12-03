<?php

namespace App\Modules\Sales;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class SalesModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'sales';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'sales',
            name: 'Sales & Quotations',
            version: '1.0.0',
            category: 'Sales & Growth',
            description: 'Quotations, sales order approvals, stock reservations, deliveries, and customer invoice generation.',
            icon: 'shopping-cart',
            isCore: false,
            dependencies: ['contacts', 'products', 'inventory'],
            permissions: [
                new PermissionDefinition('sales.orders.view', 'sales', 'view', 'View quotations and sales orders'),
                new PermissionDefinition('sales.orders.manage', 'sales', 'manage', 'Create, confirm, deliver, and invoice sales orders'),
            ],
            navigation: [
                new NavigationItem('sales', 'Sales Orders', '/sales', 'file-check', 'Commerce', 'sales.orders.view', 35),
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

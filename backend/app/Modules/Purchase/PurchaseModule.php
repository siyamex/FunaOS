<?php

namespace App\Modules\Purchase;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class PurchaseModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'purchase';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'purchase',
            name: 'Purchase & Procurement',
            version: '1.0.0',
            category: 'Supply Chain',
            description: 'Purchase requests, RFQs, approvals, purchase orders, goods receipts, and 3-way vendor bill matching.',
            icon: 'truck',
            isCore: false,
            dependencies: ['contacts', 'products', 'inventory'],
            permissions: [
                new PermissionDefinition('purchase.orders.view', 'purchase', 'view', 'View purchase requests and purchase orders'),
                new PermissionDefinition('purchase.orders.manage', 'purchase', 'manage', 'Approve, order, receive goods, and generate supplier bills'),
            ],
            navigation: [
                new NavigationItem('purchase', 'Purchase Orders', '/purchase', 'blocks', 'Supply Chain', 'purchase.orders.view', 40),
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

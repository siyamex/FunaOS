<?php

namespace App\Modules\Ecommerce;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class EcommerceModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'ecommerce';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'ecommerce',
            name: 'eCommerce Storefront',
            version: '1.0.0',
            category: 'Digital Presence',
            description: 'Online storefront catalog, cart & coupon checkout integrated with inventory, sales orders, invoicing, and GL.',
            icon: 'shopping-bag',
            isCore: false,
            dependencies: ['contacts', 'products', 'inventory', 'sales', 'invoicing', 'accounting'],
            permissions: [
                new PermissionDefinition('ecommerce.store.view', 'ecommerce', 'view', 'View online storefront, coupons, reviews, and orders'),
                new PermissionDefinition('ecommerce.store.manage', 'ecommerce', 'manage', 'Manage coupons, storefront checkout, and reviews'),
            ],
            navigation: [
                new NavigationItem('ecommerce', 'eCommerce', '/ecommerce', 'blocks', 'Commerce', 'ecommerce.store.view', 42),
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

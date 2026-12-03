<?php

namespace App\Modules\Products;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class ProductsModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'products';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'products',
            name: 'Products & Catalog',
            version: '1.0.0',
            category: 'Master Data',
            description: 'Centralized SKUs, barcodes, service items, categories, UoM, pricing, tax rates, and reorder rules.',
            icon: 'package',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('products.catalog.view', 'products', 'view', 'View products and categories'),
                new PermissionDefinition('products.catalog.manage', 'products', 'manage', 'Create and manage products and pricing'),
            ],
            navigation: [
                new NavigationItem('products', 'Products', '/products', 'blocks', 'Operations', 'products.catalog.view', 25),
            ],
            searchProviders: [ProductsSearchProvider::class],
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

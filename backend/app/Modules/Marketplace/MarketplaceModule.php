<?php

namespace App\Modules\Marketplace;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class MarketplaceModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'marketplace';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'marketplace',
            name: 'App & Localization Marketplace',
            version: '1.0.0',
            category: 'Ecosystem',
            description: 'Discover and install verified industry packages, country tax/payroll localizations, themes, and extensions.',
            icon: 'store',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('marketplace.listings.view', 'marketplace', 'view', 'Browse marketplace apps and localization packages'),
                new PermissionDefinition('marketplace.listings.install', 'marketplace', 'install', 'Install and license marketplace packages', ['all']),
            ],
            navigation: [
                new NavigationItem('marketplace', 'Marketplace', '/marketplace', 'blocks', 'Ecosystem', 'marketplace.listings.view', 85),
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

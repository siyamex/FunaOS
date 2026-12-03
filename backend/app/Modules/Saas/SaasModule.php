<?php

namespace App\Modules\Saas;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class SaasModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'saas';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'saas',
            name: 'SaaS Provisioning & Billing',
            version: '1.0.0',
            category: 'Ecosystem',
            description: 'Multi-tenant provisioning, subscription plans, usage quotas, trials, and tenant suspension controls.',
            icon: 'cloud',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('saas.tenants.view', 'saas', 'view', 'View subscription plan, usage quotas, and tenant directory', ['all']),
                new PermissionDefinition('saas.tenants.manage', 'saas', 'manage', 'Provision tenants, change subscription plans, and suspend/activate tenants', ['all']),
            ],
            navigation: [
                new NavigationItem('saas', 'SaaS & Tenants', '/saas', 'settings', 'Ecosystem', 'saas.tenants.view', 88),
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

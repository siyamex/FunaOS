<?php

namespace App\Modules\Portal;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class PortalModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'portal';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'portal',
            name: 'Customer & Vendor Portal',
            version: '1.0.0',
            category: 'Ecosystem',
            description: 'Self-service portal view for external customers (invoices, orders, tickets) and suppliers (POs, bills).',
            icon: 'external-link',
            isCore: false,
            dependencies: ['contacts', 'sales', 'purchase', 'invoicing'],
            permissions: [
                new PermissionDefinition('portal.records.view', 'portal', 'view', 'Access customer and supplier portal summaries'),
            ],
            navigation: [
                new NavigationItem('portal', 'Partner Portal', '/portal', 'users', 'Ecosystem', 'portal.records.view', 89),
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

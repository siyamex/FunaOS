<?php

namespace App\Modules\Invoicing;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class InvoicingModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'invoicing';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'invoicing',
            name: 'Invoicing & Billing',
            version: '1.0.0',
            category: 'Finance',
            description: 'Customer invoices, credit notes, supplier bills, payment registration, and automated ledger posting.',
            icon: 'receipt',
            isCore: false,
            dependencies: ['contacts', 'products', 'accounting'],
            permissions: [
                new PermissionDefinition('invoicing.invoices.view', 'invoicing', 'view', 'View customer invoices, credit notes, and supplier bills'),
                new PermissionDefinition('invoicing.invoices.manage', 'invoicing', 'manage', 'Create, post, credit, and register payments on invoices'),
            ],
            navigation: [
                new NavigationItem('invoicing', 'Invoicing', '/invoicing', 'scroll-text', 'Finance', 'invoicing.invoices.view', 50),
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

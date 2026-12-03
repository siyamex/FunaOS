<?php

namespace App\Modules\Crm;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class CrmModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'crm';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'crm',
            name: 'CRM & Sales Pipeline',
            version: '1.0.0',
            category: 'Sales & Growth',
            description: 'Leads, opportunities, configurable Kanban pipelines, lead scoring, activity timelines, and conversion.',
            icon: 'target',
            isCore: false,
            dependencies: ['core-platform', 'contacts'],
            permissions: [
                new PermissionDefinition('crm.leads.view', 'crm', 'view', 'View CRM pipelines, leads, and activities'),
                new PermissionDefinition('crm.leads.manage', 'crm', 'manage', 'Create, score, move stages, and convert CRM opportunities'),
            ],
            navigation: [
                new NavigationItem('crm', 'CRM Pipeline', '/crm', 'layout-dashboard', 'Commerce', 'crm.leads.view', 30),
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

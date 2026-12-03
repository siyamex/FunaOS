<?php

namespace App\Modules\Helpdesk;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class HelpdeskModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'helpdesk';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'helpdesk',
            name: 'Helpdesk & Support',
            version: '1.0.0',
            category: 'Support',
            description: 'Customer support ticket pipelines, SLA tracking, internal notes, resolutions, and CSAT scoring.',
            icon: 'life-buoy',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('helpdesk.tickets.view', 'helpdesk', 'view', 'View support tickets and SLA status'),
                new PermissionDefinition('helpdesk.tickets.manage', 'helpdesk', 'manage', 'Create, assign, reply, and resolve support tickets'),
            ],
            navigation: [
                new NavigationItem('helpdesk', 'Helpdesk', '/helpdesk', 'scroll-text', 'Operations', 'helpdesk.tickets.view', 61),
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

<?php

namespace App\Modules\Marketing;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class MarketingModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'marketing';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'marketing',
            name: 'Marketing & Communications',
            version: '1.0.0',
            category: 'Sales & Growth',
            description: 'Mailing lists, opt-in consent & unsubscribe tracking, and multi-channel campaign dispatch.',
            icon: 'megaphone',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('marketing.campaigns.view', 'marketing', 'view', 'View mailing lists, subscribers, and campaigns'),
                new PermissionDefinition('marketing.campaigns.manage', 'marketing', 'manage', 'Create lists, manage consent, and send campaigns'),
            ],
            navigation: [
                new NavigationItem('marketing', 'Marketing', '/marketing', 'scroll-text', 'Commerce', 'marketing.campaigns.view', 32),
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

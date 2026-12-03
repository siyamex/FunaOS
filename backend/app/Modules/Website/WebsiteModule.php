<?php

namespace App\Modules\Website;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class WebsiteModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'website';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'website',
            name: 'Website Builder & CMS',
            version: '1.0.0',
            category: 'Digital Presence',
            description: 'Visual section page builder, multilingual pages, blog/news publishing, SEO metadata, and version rollback.',
            icon: 'globe',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('website.pages.view', 'website', 'view', 'View website pages and blog posts'),
                new PermissionDefinition('website.pages.manage', 'website', 'manage', 'Design, publish, and version website pages and posts'),
            ],
            navigation: [
                new NavigationItem('website', 'Website CMS', '/website', 'layout-dashboard', 'Commerce', 'website.pages.view', 41),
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

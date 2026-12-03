<?php

namespace App\Modules\AppBuilder;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class AppBuilderModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'app-builder';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'app-builder',
            name: 'No-Code App Builder',
            version: '1.0.0',
            category: 'Platform Studio',
            description: 'Sandboxed schema-driven custom applications, fields, list/kanban views, and validated data storage without coding.',
            icon: 'app-window',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('app_builder.apps.view', 'app_builder', 'view', 'View and use custom no-code applications'),
                new PermissionDefinition('app_builder.apps.manage', 'app_builder', 'manage', 'Design, version, publish, and export custom applications'),
            ],
            navigation: [
                new NavigationItem('app-builder', 'App Studio', '/app-builder', 'layout-dashboard', 'Intelligence', 'app_builder.apps.view', 67),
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

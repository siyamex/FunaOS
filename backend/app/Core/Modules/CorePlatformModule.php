<?php

namespace App\Core\Modules;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Search\CoreSearchProvider;
use App\Core\Tenancy\Models\Tenant;

final class CorePlatformModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'core-platform';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'core-platform',
            name: 'Core Platform Engine',
            version: '1.0.0',
            category: 'System',
            description: 'Multi-company foundation, module registry, universal search, notifications, hierarchical settings, and system health.',
            icon: 'layers',
            isCore: true,
            dependencies: [],
            permissions: [
                new PermissionDefinition('core.dashboard.view', 'dashboard', 'view', 'Access the main workspace dashboard'),
                new PermissionDefinition('core.companies.view', 'companies', 'view', 'View accessible companies and departments'),
                new PermissionDefinition('core.companies.create', 'companies', 'create', 'Create new legal entities and companies', ['company', 'all']),
                new PermissionDefinition('core.companies.update', 'companies', 'update', 'Update company configuration and departments', ['company', 'all']),
                new PermissionDefinition('core.modules.view', 'modules', 'view', 'View installed and available modules'),
                new PermissionDefinition('core.modules.manage', 'modules', 'manage', 'Install, enable, disable, configure, and uninstall modules', ['all']),
                new PermissionDefinition('core.settings.view', 'settings', 'view', 'View system and company settings'),
                new PermissionDefinition('core.settings.manage', 'settings', 'manage', 'Modify system, tenant, and company settings', ['company', 'all']),
                new PermissionDefinition('core.system.health', 'system', 'health', 'Inspect database, cache, queue, and module health diagnostics', ['all']),
            ],
            navigation: [
                new NavigationItem('dashboard', 'Dashboard', '/', 'layout-dashboard', 'Workspace', 'core.dashboard.view', 10),
                new NavigationItem('modules', 'App Modules', '/modules', 'blocks', 'Administration', 'core.modules.view', 80),
                new NavigationItem('settings', 'Settings', '/settings', 'settings', 'Administration', 'core.settings.view', 90),
            ],
            settingsSchema: [
                'allow_user_timezone_override' => ['type' => 'boolean', 'label' => 'Allow User Timezone Override', 'default' => true],
                'session_idle_timeout_minutes' => ['type' => 'integer', 'label' => 'Session Idle Timeout (minutes)', 'default' => 60],
            ],
            searchProviders: [CoreSearchProvider::class],
            changelog: [
                ['version' => '1.0.0', 'date' => '2026-12-01', 'notes' => ['Initial Core Platform Engine release']],
            ],
        );
    }

    public function onInstall(Tenant $tenant): void
    {
    }

    public function onEnable(Tenant $tenant): void
    {
    }

    public function onDisable(Tenant $tenant): void
    {
    }

    public function onUninstall(Tenant $tenant, string $policy): array
    {
        return [];
    }
}

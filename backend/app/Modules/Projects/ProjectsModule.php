<?php

namespace App\Modules\Projects;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class ProjectsModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'projects';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'projects',
            name: 'Project Management',
            version: '1.0.0',
            category: 'Operations',
            description: 'Projects, Kanban tasks, dependencies, budgets, billable timesheets, and project profitability analytics.',
            icon: 'folder-kanban',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('projects.boards.view', 'projects', 'view', 'View projects, tasks, and timesheets'),
                new PermissionDefinition('projects.boards.manage', 'projects', 'manage', 'Create projects, move tasks, and log timesheets'),
            ],
            navigation: [
                new NavigationItem('projects', 'Projects', '/projects', 'layout-dashboard', 'Operations', 'projects.boards.view', 60),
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

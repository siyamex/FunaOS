<?php

namespace App\Modules\Workflow;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class WorkflowModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'workflow';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'workflow',
            name: 'Workflow Automation Engine',
            version: '1.0.0',
            category: 'Automation',
            description: 'Node-based workflow automation with conditions, dry-run testing, idempotency protection, and AI workflow drafting.',
            icon: 'git-branch',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('workflow.flows.view', 'workflow', 'view', 'View workflows and execution history'),
                new PermissionDefinition('workflow.flows.manage', 'workflow', 'manage', 'Create, publish, dry-run, and execute workflows'),
            ],
            navigation: [
                new NavigationItem('workflows', 'Workflows', '/workflows', 'blocks', 'Intelligence', 'workflow.flows.view', 66),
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

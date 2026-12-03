<?php

namespace App\Modules\Hr;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class HrModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'hr';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'hr',
            name: 'Human Resources',
            version: '1.0.0',
            category: 'Workforce',
            description: 'Employee directory, contracts, attendance tracking, leave policies & approvals, recruitment ATS, and self-service.',
            icon: 'users',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('hr.employees.view', 'hr', 'view', 'View employees, attendance, leave requests, and recruitment'),
                new PermissionDefinition('hr.employees.manage', 'hr', 'manage', 'Onboard employees, approve leave, and manage recruitment'),
            ],
            navigation: [
                new NavigationItem('hr', 'Human Resources', '/hr', 'users', 'Workforce', 'hr.employees.view', 56),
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

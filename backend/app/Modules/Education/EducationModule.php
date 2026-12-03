<?php

namespace App\Modules\Education;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class EducationModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'education';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'education',
            name: 'Education & Campus LMS',
            version: '1.0.0',
            category: 'Industry Verticals',
            description: 'Academic courses, student enrollments, attendance monitoring, and gradebooks.',
            icon: 'graduation-cap',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('education.courses.view', 'education', 'view', 'View courses, enrollments, and academic grades'),
                new PermissionDefinition('education.courses.manage', 'education', 'manage', 'Create courses, enroll students, and submit grades'),
            ],
            navigation: [
                new NavigationItem('education', 'Education & LMS', '/education', 'graduation-cap', 'Verticals', 'education.courses.view', 92),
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

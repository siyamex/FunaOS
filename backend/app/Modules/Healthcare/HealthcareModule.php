<?php

namespace App\Modules\Healthcare;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class HealthcareModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'healthcare';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'healthcare',
            name: 'Healthcare & Clinic EMR',
            version: '1.0.0',
            category: 'Industry Verticals',
            description: 'Patient MRN registry, clinical encounters, triage workflows, and diagnosis tracking.',
            icon: 'heart-pulse',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('healthcare.patients.view', 'healthcare', 'view', 'View patient directory and clinical encounters'),
                new PermissionDefinition('healthcare.records.manage', 'healthcare', 'manage', 'Register patients and record clinical encounters'),
            ],
            navigation: [
                new NavigationItem('healthcare', 'Healthcare EMR', '/healthcare', 'heart-pulse', 'Verticals', 'healthcare.patients.view', 91),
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

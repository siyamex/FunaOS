<?php

namespace App\Modules\DataImport;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class DataImportModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'data-import';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'data-import',
            name: 'Data Migration Center',
            version: '1.0.0',
            category: 'Administration',
            description: 'Universal CSV/JSON importer with field mapping, duplicate detection, mandatory preview validation, and batch history.',
            icon: 'upload',
            isCore: false,
            dependencies: ['core-platform', 'contacts', 'products'],
            permissions: [
                new PermissionDefinition('data_import.batches.view', 'data_import', 'view', 'View import batch history and validation previews'),
                new PermissionDefinition('data_import.batches.run', 'data_import', 'run', 'Validate, preview, and commit data import batches'),
            ],
            navigation: [
                new NavigationItem('data-import', 'Data Migration', '/data-import', 'scroll-text', 'Administration', 'data_import.batches.view', 82),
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

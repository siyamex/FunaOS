<?php

namespace App\Modules\Documents;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class DocumentsModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'documents';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'documents',
            name: 'Documents & Knowledge Wiki',
            version: '1.0.0',
            category: 'Productivity',
            description: 'Versioned documents, folder organization, approval workflows, and internal knowledge base wiki.',
            icon: 'file-text',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('documents.files.view', 'documents', 'view', 'View documents and knowledge base articles'),
                new PermissionDefinition('documents.files.manage', 'documents', 'manage', 'Create, version, approve, and organize documents'),
            ],
            navigation: [
                new NavigationItem('documents', 'Documents & Wiki', '/documents', 'scroll-text', 'Operations', 'documents.files.view', 62),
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

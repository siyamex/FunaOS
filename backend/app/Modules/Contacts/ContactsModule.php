<?php

namespace App\Modules\Contacts;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class ContactsModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'contacts';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'contacts',
            name: 'Contacts & Partners',
            version: '1.0.0',
            category: 'Master Data',
            description: 'Unified directory of customers, suppliers, addresses, tax IDs, credit limits, and payment terms.',
            icon: 'contact',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('contacts.records.view', 'contacts', 'view', 'View customers, suppliers, and contacts'),
                new PermissionDefinition('contacts.records.manage', 'contacts', 'manage', 'Create, update, and archive contacts'),
            ],
            navigation: [
                new NavigationItem('contacts', 'Contacts', '/contacts', 'users', 'Operations', 'contacts.records.view', 20),
            ],
            searchProviders: [ContactsSearchProvider::class],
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

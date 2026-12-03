<?php

namespace App\Modules\Accounting;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class AccountingModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'accounting';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'accounting',
            name: 'Accounting & General Ledger',
            version: '1.0.0',
            category: 'Finance',
            description: 'Double-entry general ledger, COA, immutable journal entries, reversals, fiscal period locks, bank reconciliation, fixed assets, and financial statements.',
            icon: 'landmark',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('accounting.ledger.view', 'accounting', 'view', 'View chart of accounts, journals, entries, and financial statements'),
                new PermissionDefinition('accounting.ledger.manage', 'accounting', 'manage', 'Post journal entries, reverse entries, reconcile bank lines, and depreciate assets'),
                new PermissionDefinition('accounting.periods.lock', 'accounting', 'lock', 'Close and lock fiscal periods against backdated postings', ['company', 'all']),
            ],
            navigation: [
                new NavigationItem('accounting', 'Accounting', '/accounting', 'shield-check', 'Finance', 'accounting.ledger.view', 55),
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

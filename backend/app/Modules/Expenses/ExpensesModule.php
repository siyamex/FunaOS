<?php

namespace App\Modules\Expenses;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class ExpensesModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'expenses';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'expenses',
            name: 'Expense Management',
            version: '1.0.0',
            category: 'Operations',
            description: 'Employee expense claims, manager approvals, and automated General Ledger reimbursement postings.',
            icon: 'receipt',
            isCore: false,
            dependencies: ['core-platform', 'accounting'],
            permissions: [
                new PermissionDefinition('expenses.claims.view', 'expenses', 'view', 'Submit and view expense claims'),
                new PermissionDefinition('expenses.claims.approve', 'expenses', 'approve', 'Approve and post expense claims to accounting', ['company', 'all']),
            ],
            navigation: [
                new NavigationItem('expenses', 'Expenses', '/expenses', 'file-check', 'Finance', 'expenses.claims.view', 59),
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

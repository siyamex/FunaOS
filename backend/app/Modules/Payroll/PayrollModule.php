<?php

namespace App\Modules\Payroll;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class PayrollModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'payroll';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'payroll',
            name: 'Deterministic Payroll Engine',
            version: '1.0.0',
            category: 'Workforce',
            description: 'Auditable, deterministic BCmath payroll batches, overtime/allowance rules, tax/pension localization packages, and GL posting.',
            icon: 'banknote',
            isCore: false,
            dependencies: ['hr', 'accounting'],
            permissions: [
                new PermissionDefinition('payroll.runs.view', 'payroll', 'view', 'View payroll runs and payslips'),
                new PermissionDefinition('payroll.runs.manage', 'payroll', 'manage', 'Generate, approve, and post payroll batches to accounting'),
            ],
            navigation: [
                new NavigationItem('payroll', 'Payroll', '/payroll', 'file-check', 'Workforce', 'payroll.runs.view', 58),
            ],
            settingsSchema: [
                'income_tax_percent' => ['type' => 'string', 'label' => 'Default Income Tax %', 'default' => '10'],
                'pension_percent' => ['type' => 'string', 'label' => 'Employee Pension %', 'default' => '7'],
                'overtime_multiplier' => ['type' => 'string', 'label' => 'Overtime Rate Multiplier', 'default' => '1.5'],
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

<?php

namespace App\Core\Modules;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class CoreAuditModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'core-audit';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'core-audit',
            name: 'Audit & Compliance Ledger',
            version: '1.0.0',
            category: 'Compliance',
            description: 'Append-only, SHA-256 hash-chained audit trail with integrity verification across security and configuration events.',
            icon: 'file-check',
            isCore: true,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('core.audit.view', 'audit', 'view', 'Inspect audit log entries and verify cryptographic hash chain', ['company', 'all']),
            ],
            navigation: [
                new NavigationItem('audit-logs', 'Audit Logs', '/audit-logs', 'scroll-text', 'Security', 'core.audit.view', 70),
            ],
            settingsSchema: [
                'retention_days' => ['type' => 'integer', 'label' => 'Audit Retention (days)', 'default' => 365],
            ],
            changelog: [
                ['version' => '1.0.0', 'date' => '2026-12-01', 'notes' => ['SHA-256 hash-chained tamper-evident audit logging']],
            ],
        );
    }

    public function onInstall(Tenant $tenant): void
    {
    }

    public function onEnable(Tenant $tenant): void
    {
    }

    public function onDisable(Tenant $tenant): void
    {
    }

    public function onUninstall(Tenant $tenant, string $policy): array
    {
        return [];
    }
}

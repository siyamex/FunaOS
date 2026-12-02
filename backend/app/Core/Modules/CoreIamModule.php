<?php

namespace App\Core\Modules;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class CoreIamModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'core-iam';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'core-iam',
            name: 'Identity & Access Management',
            version: '1.0.0',
            category: 'Security',
            description: 'Central identity, TOTP MFA, API tokens, RBAC/ABAC roles with inheritance, overrides, and Permission Simulator.',
            icon: 'shield-check',
            isCore: true,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('core.users.view', 'users', 'view', 'View user directory and memberships'),
                new PermissionDefinition('core.users.create', 'users', 'create', 'Invite or create users in the tenant', ['company', 'all']),
                new PermissionDefinition('core.users.update', 'users', 'update', 'Update user profiles, status, and company memberships', ['company', 'all']),
                new PermissionDefinition('core.iam.view', 'iam', 'view', 'View roles and permission catalog'),
                new PermissionDefinition('core.iam.manage', 'iam', 'manage', 'Create/update roles, assign user roles, and set permission overrides', ['all']),
                new PermissionDefinition('core.iam.simulate', 'iam', 'simulate', 'Run the Permission Simulator for any user and company', ['all']),
            ],
            navigation: [
                new NavigationItem('iam-users', 'Users & Access', '/iam/users', 'users', 'Security', 'core.users.view', 60),
                new NavigationItem('iam-roles', 'Roles & Simulator', '/iam/roles', 'shield', 'Security', 'core.iam.view', 65),
            ],
            settingsSchema: [
                'max_failed_login_attempts' => ['type' => 'integer', 'label' => 'Max Failed Login Attempts', 'default' => 5],
                'lockout_minutes' => ['type' => 'integer', 'label' => 'Account Lockout Duration (minutes)', 'default' => 15],
                'require_mfa_for_admins' => ['type' => 'boolean', 'label' => 'Require MFA for Administrators', 'default' => false],
            ],
            changelog: [
                ['version' => '1.0.0', 'date' => '2026-12-01', 'notes' => ['RBAC, inheritance, overrides, TOTP MFA, and Permission Simulator']],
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

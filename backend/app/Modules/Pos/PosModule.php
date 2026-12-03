<?php

namespace App\Modules\Pos;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class PosModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'pos';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'pos',
            name: 'Point of Sale (POS)',
            version: '1.0.0',
            category: 'Retail & Hospitality',
            description: 'Fast retail checkout, terminal shifts, idempotent offline-first sync, automatic stock deduction & GL posting.',
            icon: 'store',
            isCore: false,
            dependencies: ['inventory', 'invoicing', 'accounting'],
            permissions: [
                new PermissionDefinition('pos.register.view', 'pos', 'view', 'View POS shifts and receipts'),
                new PermissionDefinition('pos.register.operate', 'pos', 'operate', 'Open/close shifts and process POS sales'),
            ],
            navigation: [
                new NavigationItem('pos', 'Point of Sale', '/pos', 'blocks', 'Commerce', 'pos.register.view', 38),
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

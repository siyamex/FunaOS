<?php

namespace App\Core\ModuleEngine\Contracts;

use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\Tenancy\Models\Tenant;

interface ModuleInterface
{
    public function slug(): string;

    public function manifest(): ModuleManifest;

    public function onInstall(Tenant $tenant): void;

    public function onEnable(Tenant $tenant): void;

    public function onDisable(Tenant $tenant): void;

    /**
     * @param  string  $policy  'retain_data' | 'export_and_purge'
     */
    public function onUninstall(Tenant $tenant, string $policy): array;
}

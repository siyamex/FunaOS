<?php

namespace App\Modules\Collaboration;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class CollaborationModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'collaboration';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'collaboration',
            name: 'Collaboration & Team Chat',
            version: '1.0.0',
            category: 'Productivity',
            description: 'Universal record-level discussions, internal notes, mentions, and team messaging channels.',
            icon: 'messages-square',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('collaboration.channels.view', 'collaboration', 'view', 'Read team channels and record comments'),
                new PermissionDefinition('collaboration.channels.post', 'collaboration', 'post', 'Post messages in channels and record discussions'),
            ],
            navigation: [
                new NavigationItem('collaboration', 'Team Channels', '/collaboration', 'users', 'Workspace', 'collaboration.channels.view', 15),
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

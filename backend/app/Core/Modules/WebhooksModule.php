<?php

namespace App\Core\Modules;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Modules\Webhooks\Models\WebhookEndpoint;
use App\Core\Tenancy\Models\Tenant;

final class WebhooksModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'webhooks';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'webhooks',
            name: 'Outbound Webhooks',
            version: '1.0.0',
            category: 'Integrations',
            description: 'Subscribe external HTTP endpoints to platform events with signed HMAC payloads and test deliveries.',
            icon: 'webhook',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('webhooks.endpoints.view', 'webhooks', 'view', 'View configured webhook endpoints'),
                new PermissionDefinition('webhooks.endpoints.manage', 'webhooks', 'manage', 'Create, test, toggle, and delete webhook endpoints', ['company', 'all']),
            ],
            navigation: [
                new NavigationItem('webhooks', 'Webhooks', '/webhooks', 'webhook', 'Administration', 'webhooks.endpoints.view', 75),
            ],
            settingsSchema: [
                'signing_algorithm' => ['type' => 'string', 'label' => 'HMAC Signing Algorithm', 'default' => 'sha256'],
                'timeout_seconds' => ['type' => 'integer', 'label' => 'Request Timeout (seconds)', 'default' => 10],
            ],
            changelog: [
                ['version' => '1.0.0', 'date' => '2026-12-01', 'notes' => ['Outbound webhook subscriptions with encrypted secrets and test dispatch']],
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
        if ($policy !== 'export_and_purge') {
            return [];
        }

        $records = WebhookEndpoint::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->get()
            ->map(fn (WebhookEndpoint $ep) => [
                'id' => $ep->id,
                'company_id' => $ep->company_id,
                'name' => $ep->name,
                'url' => $ep->url,
                'events' => $ep->events,
                'is_active' => $ep->is_active,
            ])
            ->all();

        WebhookEndpoint::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->delete();

        return $records;
    }
}

<?php

namespace App\Modules\AiAssistant;

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class AiAssistantModule implements ModuleInterface
{
    public function slug(): string
    {
        return 'ai-assistant';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: 'ai-assistant',
            name: 'AI Business Assistant',
            version: '1.0.0',
            category: 'Intelligence',
            description: 'Context-aware AI orchestrator with OpenAI/Gemini/Anthropic/local provider config, risk-tiered tools, and approval gates.',
            icon: 'sparkles',
            isCore: false,
            dependencies: ['core-platform', 'core-iam'],
            permissions: [
                new PermissionDefinition('ai.assistant.use', 'ai', 'use', 'Query AI assistant and invoke authorized read-only tools'),
                new PermissionDefinition('ai.assistant.approve', 'ai', 'approve', 'Approve write/financial AI actions and configure LLM providers', ['company', 'all']),
            ],
            navigation: [
                new NavigationItem('ai-assistant', 'AI & Providers', '/ai', 'shield-check', 'Intelligence', 'ai.assistant.use', 65),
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

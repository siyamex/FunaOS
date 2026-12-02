<?php

namespace App\Modules\AiAssistant\Http\Controllers;

use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\AiAssistant\Models\AiActionLog;
use App\Modules\AiAssistant\Models\AiProviderConfig;
use App\Modules\AiAssistant\Services\AiOrchestratorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly AiOrchestratorService $ai,
    ) {}

    public function overview(): JsonResponse
    {
        $this->ensureEnabled();

        return response()->json([
            'data' => [
                'providers' => AiProviderConfig::query()->orderByDesc('is_default')->get(),
                'tools' => $this->ai->toolRegistry(),
                'logs' => AiActionLog::query()->orderByDesc('created_at')->limit(30)->get(),
            ],
        ]);
    }

    public function saveProvider(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'provider' => ['required', 'in:openai,gemini,anthropic,openai_compatible'],
            'model_name' => ['required', 'string', 'max:120'],
            'endpoint_url' => ['nullable', 'url'],
            'api_key' => ['nullable', 'string'],
            'is_default' => ['boolean'],
        ]);

        if (! empty($data['is_default'])) {
            AiProviderConfig::query()->update(['is_default' => false]);
        }

        $cfg = AiProviderConfig::query()->create([
            'provider' => $data['provider'],
            'model_name' => $data['model_name'],
            'endpoint_url' => $data['endpoint_url'] ?? null,
            'api_key_encrypted' => $data['api_key'] ?? null,
            'is_default' => $data['is_default'] ?? true,
            'is_active' => true,
        ]);

        return response()->json(['data' => $cfg], 201);
    }

    public function prompt(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate(['prompt' => ['required', 'string', 'max:2000']]);

        $log = $this->ai->handlePrompt($data['prompt'], $request->user(), $this->context->company());

        return response()->json(['data' => $log]);
    }

    public function approve(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $log = AiActionLog::query()->findOrFail($id);

        return response()->json([
            'data' => $this->ai->approveAction($log, $request->user(), $this->context->company()),
        ]);
    }

    public function draftWorkflow(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate(['description' => ['required', 'string', 'max:1000']]);

        return response()->json([
            'data' => $this->ai->generateWorkflowDraft($data['description']),
        ]);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'ai-assistant')) {
            throw new DomainException('AI Assistant module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

<?php

namespace App\Modules\AiAssistant\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\AiAssistant\Models\AiActionLog;
use App\Modules\AiAssistant\Models\AiProviderConfig;
use App\Modules\AiAssistant\Services\AiOrchestratorService;
use App\Modules\AiAssistant\Services\LlmProviderClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AiController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly AiOrchestratorService $ai,
        private readonly LlmProviderClient $llm,
        private readonly AuditLogService $audit,
    ) {}

    public function overview(Request $request): JsonResponse
    {
        $this->ensureEnabled();

        $query = AiActionLog::query()->orderByDesc('created_at');
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return response()->json([
            'data' => [
                'providers' => AiProviderConfig::query()->orderByDesc('is_default')->get(),
                'tools' => $this->ai->toolRegistry(),
                'logs' => $query->limit(30)->get(),
            ],
        ]);
    }

    public function exportLogsCsv(Request $request): StreamedResponse
    {
        $this->ensureEnabled();

        $query = AiActionLog::query()->orderByDesc('created_at');
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($risk = $request->query('risk_tier')) {
            $query->where('risk_tier', $risk);
        }

        $rows = $query->get()->map(fn (AiActionLog $log) => [
            $log->id,
            $log->prompt,
            $log->tool_name,
            $log->risk_tier,
            $log->status,
            $log->created_at?->toIso8601String() ?? '',
        ])->all();

        $this->audit->record('ai.logs.exported', 'ai_action_log', $this->context->company()->id, null, [
            'row_count' => count($rows),
            'status_filter' => $request->query('status'),
        ]);

        return CsvExport::streamDownload(
            'ai-action-logs-'.now()->format('Y-m-d').'.csv',
            ['Log ID', 'Prompt', 'Tool Name', 'Risk Tier', 'Status', 'Executed At'],
            $rows,
        );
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

    public function reject(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $log = AiActionLog::query()->findOrFail($id);

        if ($log->status !== 'preview_pending_approval') {
            throw new DomainException(
                'Only pending AI action previews can be rejected.',
                'INVALID_AI_ACTION_STATE',
                422,
            );
        }

        $log->update(['status' => 'rejected']);

        $this->audit->record('ai.action.rejected', 'ai_action_log', $log->id, null, [
            'tool_name' => $log->tool_name,
            'rejected_by' => $request->user()->email,
        ]);

        return response()->json(['data' => $log->fresh()]);
    }

    public function draftWorkflow(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate(['description' => ['required', 'string', 'max:1000']]);

        return response()->json([
            'data' => $this->ai->generateWorkflowDraft($data['description']),
        ]);
    }

    public function testProvider(string $id): JsonResponse
    {
        $this->ensureEnabled();
        $cfg = AiProviderConfig::query()->findOrFail($id);
        $reply = $this->llm->complete($cfg, 'Respond with a brief acknowledgement.', 'Connectivity test: reply OK.');

        return response()->json([
            'data' => [
                'provider_id' => $cfg->id,
                'provider' => $cfg->provider,
                'model_name' => $cfg->model_name,
                'reachable' => $reply !== null && trim($reply) !== '',
                'sample_reply' => $reply,
            ],
        ]);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'ai-assistant')) {
            throw new DomainException('AI Assistant module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

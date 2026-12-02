<?php

namespace App\Modules\Workflow\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Workflow\Models\Workflow;
use App\Modules\Workflow\Models\WorkflowExecution;
use App\Modules\Workflow\Services\WorkflowEngineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkflowController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly WorkflowEngineService $engine,
        private readonly AuditLogService $audit,
    ) {}

    public function index(): JsonResponse
    {
        $this->ensureEnabled();

        return response()->json([
            'data' => Workflow::query()->with('executions')->orderByDesc('updated_at')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'trigger_event' => ['required', 'string', 'max:120'],
            'nodes' => ['required', 'array', 'min:1'],
            'is_published' => ['boolean'],
        ]);

        $wf = Workflow::query()->create([
            'company_id' => $this->context->companyId(),
            'name' => $data['name'],
            'trigger_event' => $data['trigger_event'],
            'nodes' => $data['nodes'],
            'version' => 1,
            'is_published' => $data['is_published'] ?? false,
            'created_by' => $request->user()->id,
        ]);

        $this->audit->record('workflow.created', 'workflow', $wf->id, null, [
            'name' => $wf->name,
            'trigger_event' => $wf->trigger_event,
        ]);

        return response()->json(['data' => $wf->load('executions')], 201);
    }

    public function publish(string $id): JsonResponse
    {
        $this->ensureEnabled();
        $wf = Workflow::query()->findOrFail($id);
        $wf->update(['is_published' => true, 'version' => $wf->version + 1]);

        $this->audit->record('workflow.published', 'workflow', $wf->id, null, [
            'name' => $wf->name,
            'version' => $wf->version,
        ]);

        return response()->json(['data' => $wf->fresh()]);
    }

    public function unpublish(string $id): JsonResponse
    {
        $this->ensureEnabled();
        $wf = Workflow::query()->findOrFail($id);
        $wf->update(['is_published' => false]);

        $this->audit->record('workflow.unpublished', 'workflow', $wf->id, null, [
            'name' => $wf->name,
            'version' => $wf->version,
        ]);

        return response()->json(['data' => $wf->fresh()]);
    }

    public function exportExecutionsCsv(string $id): StreamedResponse
    {
        $this->ensureEnabled();
        $wf = Workflow::query()->with('executions')->findOrFail($id);

        $rows = $wf->executions->sortByDesc('created_at')->map(fn (WorkflowExecution $ex) => [
            $ex->id,
            $wf->name,
            $wf->trigger_event,
            $ex->is_dry_run ? 'dry_run' : 'live',
            $ex->status,
            $ex->idempotency_key ?? '',
            $ex->created_at?->toIso8601String() ?? '',
        ])->values()->all();

        $this->audit->record('workflow.executions.exported', 'workflow', $wf->id, null, [
            'row_count' => count($rows),
        ]);

        return CsvExport::streamDownload(
            'workflow-executions-' . now()->format('Y-m-d') . '.csv',
            ['Execution ID', 'Workflow', 'Trigger Event', 'Mode', 'Status', 'Idempotency Key', 'Executed At'],
            $rows,
        );
    }

    public function execute(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $wf = Workflow::query()->findOrFail($id);
        $data = $request->validate([
            'dry_run' => ['boolean'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
            'payload' => ['nullable', 'array'],
        ]);

        $exec = $this->engine->execute(
            workflow: $wf,
            payload: $data['payload'] ?? [],
            actor: $request->user(),
            dryRun: (bool) ($data['dry_run'] ?? false),
            idempotencyKey: $data['idempotency_key'] ?? null,
        );

        $this->audit->record('workflow.executed', 'workflow_execution', $exec->id, null, [
            'workflow_id' => $wf->id,
            'is_dry_run' => $exec->is_dry_run,
            'status' => $exec->status,
        ]);

        return response()->json(['data' => $exec], 201);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'workflow')) {
            throw new DomainException('Workflow module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

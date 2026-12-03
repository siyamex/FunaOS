<?php

namespace App\Modules\Projects\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Invoicing\Services\InvoiceService;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectTask;
use App\Modules\Projects\Models\ProjectTimesheet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectsController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly InvoiceService $invoices,
        private readonly AuditLogService $audit,
    ) {}

    public function overview(): JsonResponse
    {
        $this->ensureEnabled();

        $projects = Project::query()
            ->with(['tasks', 'timesheets'])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Project $p) => $this->formatProjectPayload($p));

        return response()->json(['data' => $projects]);
    }

    private function formatProjectPayload(Project $p): array
    {
        $loggedHours = $p->timesheets->reduce(fn (string $c, ProjectTimesheet $t) => Decimal::add($c, (string) $t->hours), '0.000000');
        $billableValue = Decimal::mul($loggedHours, (string) $p->hourly_rate);
        $budgetRemaining = Decimal::sub((string) $p->budget_amount, $billableValue);

        return [
            ...$p->toArray(),
            'logged_hours' => $loggedHours,
            'billable_value' => $billableValue,
            'budget_remaining' => $budgetRemaining,
        ];
    }

    public function storeProject(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'alpha_dash'],
            'name' => ['required', 'string', 'max:255'],
            'budget_amount' => ['nullable', 'numeric', 'min:0'],
            'hourly_rate' => ['nullable', 'numeric', 'min:0'],
        ]);

        $project = Project::query()->create([
            'code' => strtoupper($data['code']),
            'name' => $data['name'],
            'budget_amount' => Decimal::normalize((string) ($data['budget_amount'] ?? '0')),
            'hourly_rate' => Decimal::normalize((string) ($data['hourly_rate'] ?? '75')),
            'manager_user_id' => $request->user()->id,
            'status' => 'active',
            'start_date' => now()->toDateString(),
        ]);

        return response()->json(['data' => $project->load('tasks', 'timesheets')], 201);
    }

    public function updateStatus(Request $request, string $projectId): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'status' => ['required', 'in:active,on_hold,completed,cancelled'],
        ]);

        $project = Project::query()->findOrFail($projectId);
        $previous = $project->status;
        $project->update(['status' => $data['status']]);

        $this->audit->record('projects.project.status_updated', 'project', $project->id, ['status' => $previous], ['status' => $project->status]);

        return response()->json(['data' => $this->formatProjectPayload($project->fresh()->load(['tasks', 'timesheets']))]);
    }

    public function exportTimesheetsCsv(string $projectId): StreamedResponse
    {
        $this->ensureEnabled();
        $project = Project::query()->with(['tasks', 'timesheets'])->findOrFail($projectId);
        $tasksById = $project->tasks->keyBy('id');

        $rows = $project->timesheets->sortBy('work_date')->map(function (ProjectTimesheet $t) use ($project, $tasksById) {
            $taskTitle = $t->task_id ? ($tasksById->get($t->task_id)?->title ?? '') : '';
            $rate = Decimal::round((string) $project->hourly_rate, 2);
            $value = $t->is_billable
                ? Decimal::round(Decimal::mul((string) $t->hours, (string) $project->hourly_rate), 2)
                : '0.00';

            return [
                $t->work_date?->toDateString() ?? '',
                $project->code,
                $taskTitle,
                Decimal::round((string) $t->hours, 2),
                $t->is_billable ? 'yes' : 'no',
                $rate,
                $value,
                $t->description ?? '',
            ];
        })->values()->all();

        $this->audit->record('projects.timesheets.exported', 'project', $project->id, null, [
            'project_code' => $project->code,
            'row_count' => count($rows),
        ]);

        return CsvExport::streamDownload(
            strtolower($project->code).'-timesheets-'.now()->format('Y-m-d').'.csv',
            ['Work Date', 'Project Code', 'Task', 'Hours', 'Billable', 'Hourly Rate', 'Billable Value', 'Description'],
            $rows,
        );
    }

    public function storeTask(Request $request, string $projectId): JsonResponse
    {
        $this->ensureEnabled();
        $project = Project::query()->findOrFail($projectId);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'priority' => ['sometimes', 'in:low,medium,high,urgent'],
            'estimated_hours' => ['nullable', 'numeric', 'min:0'],
            'due_date' => ['nullable', 'date'],
        ]);

        $task = ProjectTask::query()->create([
            'project_id' => $project->id,
            'title' => $data['title'],
            'priority' => $data['priority'] ?? 'medium',
            'estimated_hours' => $data['estimated_hours'] ?? 0,
            'due_date' => $data['due_date'] ?? null,
            'stage' => 'todo',
            'assignee_user_id' => $request->user()->id,
        ]);

        return response()->json(['data' => $task], 201);
    }

    public function moveTask(Request $request, string $taskId): JsonResponse
    {
        $this->ensureEnabled();
        $task = ProjectTask::query()->findOrFail($taskId);
        $data = $request->validate(['stage' => ['required', 'in:todo,in_progress,review,done']]);
        $task->update(['stage' => $data['stage']]);

        return response()->json(['data' => $task->fresh()]);
    }

    public function logTime(Request $request, string $projectId): JsonResponse
    {
        $this->ensureEnabled();
        $project = Project::query()->findOrFail($projectId);
        $data = $request->validate([
            'task_id' => ['nullable', 'uuid'],
            'hours' => ['required', 'numeric', 'gt:0', 'max:24'],
            'work_date' => ['nullable', 'date'],
            'is_billable' => ['boolean'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $ts = ProjectTimesheet::query()->create([
            'project_id' => $project->id,
            'task_id' => $data['task_id'] ?? null,
            'user_id' => $request->user()->id,
            'work_date' => $data['work_date'] ?? now()->toDateString(),
            'hours' => $data['hours'],
            'is_billable' => $data['is_billable'] ?? true,
            'description' => $data['description'] ?? null,
        ]);

        return response()->json(['data' => $ts], 201);
    }

    public function generateInvoice(Request $request, string $projectId): JsonResponse
    {
        $this->ensureEnabled();
        $project = Project::query()->with('timesheets')->findOrFail($projectId);
        $data = $request->validate([
            'contact_id' => ['required', 'uuid'],
            'tax_rate_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'post_immediately' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $contact = Contact::query()->findOrFail($data['contact_id']);
        $billable = $project->timesheets->filter(
            fn (ProjectTimesheet $t) => (bool) $t->is_billable && empty($t->invoice_id) && Decimal::comp((string) $t->hours, '0') > 0,
        );

        if ($billable->isEmpty()) {
            throw new DomainException('No unbilled billable timesheet hours remain for this project.', 'NO_BILLABLE_HOURS', 422);
        }

        $taxPct = (string) ($data['tax_rate_percent'] ?? '0');
        $lines = $billable->map(function (ProjectTimesheet $t) use ($project, $taxPct) {
            $desc = $t->description ?: 'Billable project hours';
            $date = $t->work_date ? $t->work_date->format('Y-m-d') : '';

            return [
                'description' => trim("{$project->code} ({$date}) — {$desc}"),
                'quantity' => (string) $t->hours,
                'unit_price' => (string) $project->hourly_rate,
                'tax_rate_percent' => $taxPct,
            ];
        })->values()->all();

        $invoice = $this->invoices->createInvoice(
            company: $this->context->company(),
            contact: $contact,
            invoiceType: 'customer_invoice',
            lines: $lines,
            notes: $data['notes'] ?? "Timesheet billing for project {$project->code} — {$project->name}",
            actor: $request->user(),
            postImmediately: (bool) ($data['post_immediately'] ?? false),
        );

        ProjectTimesheet::query()
            ->whereIn('id', $billable->pluck('id')->all())
            ->update(['invoice_id' => $invoice->id]);

        return response()->json(['data' => $invoice], 201);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'projects')) {
            throw new DomainException('Projects module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

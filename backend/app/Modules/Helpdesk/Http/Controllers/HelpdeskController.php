<?php

namespace App\Modules\Helpdesk\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Helpdesk\Models\HelpdeskComment;
use App\Modules\Helpdesk\Models\HelpdeskTicket;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectTask;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HelpdeskController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly AuditLogService $audit,
    ) {}

    public function index(): JsonResponse
    {
        $this->ensureEnabled();

        $tickets = HelpdeskTicket::query()
            ->with('comments')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (HelpdeskTicket $t) => [
                ...$t->toArray(),
                'sla_breached' => $this->isSlaBreached($t),
            ]);

        return response()->json(['data' => $tickets]);
    }

    public function slaSummary(): JsonResponse
    {
        $this->ensureEnabled();
        $tickets = HelpdeskTicket::query()->get();
        $total = $tickets->count();
        $open = 0;
        $resolved = 0;
        $breached = 0;
        $csatSum = '0';
        $csatCount = 0;

        foreach ($tickets as $t) {
            if (in_array($t->stage, ['resolved', 'closed'], true)) {
                $resolved++;
            } else {
                $open++;
            }
            if ($this->isSlaBreached($t)) {
                $breached++;
            }
            if ($t->csat_rating !== null) {
                $csatSum = Decimal::add($csatSum, (string) $t->csat_rating);
                $csatCount++;
            }
        }

        $compliant = $total - $breached;
        $compliancePct = $total > 0
            ? Decimal::round(Decimal::mul(Decimal::div((string) $compliant, (string) $total), '100'), 2)
            : '100.00';
        $avgCsat = $csatCount > 0
            ? Decimal::round(Decimal::div($csatSum, (string) $csatCount), 2)
            : null;

        return response()->json([
            'data' => [
                'total_tickets' => $total,
                'open_tickets' => $open,
                'resolved_tickets' => $resolved,
                'sla_breached_count' => $breached,
                'sla_compliance_percent' => $compliancePct,
                'avg_csat' => $avgCsat,
            ],
        ]);
    }

    public function exportCsv(): StreamedResponse
    {
        $this->ensureEnabled();
        $tickets = HelpdeskTicket::query()->orderByDesc('created_at')->get();

        $rows = $tickets->map(fn (HelpdeskTicket $t) => [
            $t->ticket_number,
            $t->subject,
            $t->priority,
            $t->stage,
            $t->sla_due_at?->toIso8601String() ?? '',
            $t->resolved_at?->toIso8601String() ?? '',
            $this->isSlaBreached($t) ? 'yes' : 'no',
            $t->csat_rating !== null ? (string) $t->csat_rating : '',
            $t->created_at?->toIso8601String() ?? '',
        ])->all();

        $this->audit->record('helpdesk.tickets.exported', 'helpdesk_ticket', null, null, [
            'row_count' => count($rows),
        ]);

        return CsvExport::streamDownload(
            'helpdesk-tickets-'.now()->format('Y-m-d').'.csv',
            ['Ticket #', 'Subject', 'Priority', 'Stage', 'SLA Due At', 'Resolved At', 'SLA Breached', 'CSAT Rating', 'Created At'],
            $rows,
        );
    }

    private function isSlaBreached(HelpdeskTicket $t): bool
    {
        if (! $t->sla_due_at) {
            return false;
        }
        if ($t->resolved_at) {
            return $t->resolved_at->gt($t->sla_due_at);
        }

        return ! in_array($t->stage, ['resolved', 'closed'], true) && now()->gt($t->sla_due_at);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'priority' => ['sometimes', 'in:low,medium,high,urgent'],
            'contact_id' => ['nullable', 'uuid'],
        ]);

        $company = $this->context->company();
        $seq = HelpdeskTicket::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;
        $priority = $data['priority'] ?? 'medium';
        $slaHours = match ($priority) {
            'urgent' => 4,
            'high' => 12,
            'medium' => 24,
            default => 48,
        };

        $ticket = HelpdeskTicket::query()->create([
            'ticket_number' => sprintf('TKT-%05d', $seq),
            'contact_id' => $data['contact_id'] ?? null,
            'assigned_user_id' => $request->user()->id,
            'subject' => $data['subject'],
            'description' => $data['description'],
            'priority' => $priority,
            'stage' => 'new',
            'sla_due_at' => now()->addHours($slaHours),
        ]);

        return response()->json(['data' => $ticket->load('comments')], 201);
    }

    public function updateStage(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $ticket = HelpdeskTicket::query()->findOrFail($id);
        $data = $request->validate([
            'stage' => ['required', 'in:new,in_progress,waiting_customer,resolved,closed'],
            'csat_rating' => ['nullable', 'integer', 'min:1', 'max:5'],
        ]);

        $ticket->update([
            'stage' => $data['stage'],
            'resolved_at' => in_array($data['stage'], ['resolved', 'closed'], true) ? ($ticket->resolved_at ?? now()) : null,
            'csat_rating' => $data['csat_rating'] ?? $ticket->csat_rating,
        ]);

        return response()->json(['data' => $ticket->fresh()->load('comments')]);
    }

    public function addComment(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $ticket = HelpdeskTicket::query()->findOrFail($id);
        $data = $request->validate([
            'body' => ['required', 'string'],
            'is_internal' => ['boolean'],
        ]);

        $comment = HelpdeskComment::query()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $request->user()->id,
            'is_internal' => $data['is_internal'] ?? false,
            'body' => $data['body'],
        ]);

        return response()->json(['data' => $comment], 201);
    }

    public function assignTicket(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $ticket = HelpdeskTicket::query()->findOrFail($id);
        $data = $request->validate(['assigned_user_id' => ['required', 'uuid']]);

        $ticket->update(['assigned_user_id' => $data['assigned_user_id']]);
        $this->audit->record('helpdesk.ticket.assigned', 'helpdesk_ticket', $ticket->id, null, ['assigned_user_id' => $data['assigned_user_id']]);

        return response()->json(['data' => $ticket->fresh()->load('comments')]);
    }

    public function escalateToProject(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $ticket = HelpdeskTicket::query()->findOrFail($id);
        $data = $request->validate([
            'project_id' => ['nullable', 'uuid'],
            'priority' => ['nullable', 'in:low,medium,high,urgent'],
        ]);

        $project = ! empty($data['project_id'])
            ? Project::query()->findOrFail($data['project_id'])
            : (Project::query()->where('status', 'active')->orderByDesc('created_at')->first()
                ?? Project::query()->create([
                    'code' => 'SUP-OPS',
                    'name' => 'Support Escalations',
                    'budget_amount' => '0.000000',
                    'hourly_rate' => '0.000000',
                    'manager_user_id' => $request->user()->id,
                    'status' => 'active',
                    'start_date' => now()->toDateString(),
                ]));

        $result = DB::transaction(function () use ($ticket, $project, $data, $request) {
            $task = ProjectTask::query()->create([
                'project_id' => $project->id,
                'title' => "[{$ticket->ticket_number}] {$ticket->subject}",
                'priority' => $data['priority'] ?? $ticket->priority,
                'estimated_hours' => 0,
                'stage' => 'todo',
                'assignee_user_id' => $request->user()->id,
            ]);

            if ($ticket->stage === 'new') {
                $ticket->update(['stage' => 'in_progress']);
            }

            HelpdeskComment::query()->create([
                'ticket_id' => $ticket->id,
                'user_id' => $request->user()->id,
                'is_internal' => true,
                'body' => "Escalated to Project {$project->code} ({$project->name}) as task: {$task->title}",
            ]);

            return ['ticket' => $ticket->fresh()->load('comments'), 'task' => $task, 'project' => $project];
        });

        $this->audit->record('helpdesk.ticket.escalated', 'helpdesk_ticket', $ticket->id, null, [
            'project_id' => $project->id,
            'task_id' => $result['task']->id,
        ]);

        return response()->json(['data' => $result], 201);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'helpdesk')) {
            throw new DomainException('Helpdesk module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

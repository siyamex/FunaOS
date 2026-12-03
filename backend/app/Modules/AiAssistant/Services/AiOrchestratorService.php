<?php

namespace App\Modules\AiAssistant\Services;

use App\Core\Audit\Services\AuditLogService;
use App\Core\IAM\Services\PermissionEvaluator;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\Models\Company;
use App\Models\User;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\AiAssistant\Models\AiActionLog;
use App\Modules\AiAssistant\Models\AiProviderConfig;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Grants\Models\GrantProgram;
use App\Modules\Hr\Models\Employee;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Invoicing\Services\InvoiceService;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectTask;
use Illuminate\Support\Facades\DB;

/**
 * AI Orchestration Layer with strict PermissionEvaluator checks, risk-tiered tools,
 * action previews, explicit human confirmation for write/financial actions, and audit trails.
 */
final class AiOrchestratorService
{
    public function __construct(
        private readonly PermissionEvaluator $permissions,
        private readonly InventoryService $inventory,
        private readonly AccountingService $accounting,
        private readonly AuditLogService $audit,
        private readonly LlmProviderClient $llm,
        private readonly InvoiceService $invoices,
    ) {}

    public function toolRegistry(): array
    {
        return [
            'query_overdue_invoices' => [
                'risk_tier' => 'read_only',
                'required_permission' => 'invoicing.invoices.view',
                'description' => 'List overdue posted customer invoices for the active company.',
            ],
            'query_low_stock_items' => [
                'risk_tier' => 'read_only',
                'required_permission' => 'inventory.stock.view',
                'description' => 'List inventory items below reorder minimum quantity.',
            ],
            'query_expiring_contracts' => [
                'risk_tier' => 'read_only',
                'required_permission' => 'hr.employees.view',
                'description' => 'Find employees whose contracts expire within 45 days.',
            ],
            'query_financial_summary' => [
                'risk_tier' => 'read_only',
                'required_permission' => 'accounting.ledger.view',
                'description' => 'Summarize P&L revenue, expenses, net profit, and Balance Sheet totals.',
            ],
            'query_crm_pipeline_summary' => [
                'risk_tier' => 'read_only',
                'required_permission' => 'crm.leads.view',
                'description' => 'Summarize open CRM pipeline opportunities, weighted forecast, and conversion status.',
            ],
            'query_grants_utilization' => [
                'risk_tier' => 'read_only',
                'required_permission' => 'grants.funds.view',
                'description' => 'Summarize NGO donor grants awarded, disbursed, and remaining restricted balances.',
            ],
            'create_project_task' => [
                'risk_tier' => 'low_risk',
                'required_permission' => 'projects.boards.manage',
                'description' => 'Create a task inside a project (requires confirmation preview).',
            ],
            'draft_customer_invoice' => [
                'risk_tier' => 'financial_or_external',
                'required_permission' => 'invoicing.invoices.manage',
                'description' => 'Prepare a draft customer invoice (requires explicit approval).',
            ],
        ];
    }

    public function handlePrompt(string $prompt, User $user, Company $company): AiActionLog
    {
        $lower = mb_strtolower($prompt);

        [$toolName, $args] = $this->planToolFromPrompt($lower, $prompt);
        $registry = $this->toolRegistry();
        $toolDef = $registry[$toolName] ?? null;

        if (! $toolDef) {
            $provider = AiProviderConfig::query()
                ->where('tenant_id', $company->tenant_id)
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->first();

            $llmReply = $provider
                ? $this->llm->complete(
                    $provider,
                    "You are FunaOS AI assistant for company {$company->name} ({$company->currency_code}). Never invent financial figures.",
                    $prompt,
                )
                : null;

            return AiActionLog::query()->create([
                'tenant_id' => $company->tenant_id,
                'company_id' => $company->id,
                'user_id' => $user->id,
                'prompt' => $prompt,
                'tool_name' => $llmReply ? "llm:{$provider->provider}" : 'general_help',
                'risk_tier' => 'read_only',
                'status' => 'executed',
                'result_payload' => [
                    'summary' => $llmReply ?? 'Try asking: "Show overdue invoices", "Show low stock items", "Summarize financial statements", "Find expiring contracts", or "Create task Review Q4 budget".',
                ],
            ]);
        }

        // Security Rule #9: AI NEVER bypasses normal business authorization
        if (! $this->permissions->can($user, $toolDef['required_permission'], $company)) {
            $denied = AiActionLog::query()->create([
                'tenant_id' => $company->tenant_id,
                'company_id' => $company->id,
                'user_id' => $user->id,
                'prompt' => $prompt,
                'tool_name' => $toolName,
                'risk_tier' => $toolDef['risk_tier'],
                'tool_arguments' => $args,
                'status' => 'denied',
                'result_payload' => [
                    'error' => "Permission denied: missing [{$toolDef['required_permission']}] in {$company->name}.",
                ],
            ]);

            $this->audit->record('ai.action.denied', 'ai_action_log', $denied->id, null, ['tool' => $toolName], [], $company->tenant_id, $company->id, $user);

            throw new DomainException("AI blocked: you lack permission [{$toolDef['required_permission']}].", 'AI_PERMISSION_DENIED', 403);
        }

        // Risk Tier 1: Read-only executes immediately
        if ($toolDef['risk_tier'] === 'read_only') {
            $result = $this->executeTool($toolName, $args, $user, $company);

            $log = AiActionLog::query()->create([
                'tenant_id' => $company->tenant_id,
                'company_id' => $company->id,
                'user_id' => $user->id,
                'prompt' => $prompt,
                'tool_name' => $toolName,
                'risk_tier' => $toolDef['risk_tier'],
                'tool_arguments' => $args,
                'status' => 'executed',
                'result_payload' => $result,
            ]);

            $this->audit->record('ai.action.executed', 'ai_action_log', $log->id, null, ['tool' => $toolName], [], $company->tenant_id, $company->id, $user);

            return $log;
        }

        // Risk Tiers 2-4: Stage preview & require explicit confirmation
        $log = AiActionLog::query()->create([
            'tenant_id' => $company->tenant_id,
            'company_id' => $company->id,
            'user_id' => $user->id,
            'prompt' => $prompt,
            'tool_name' => $toolName,
            'risk_tier' => $toolDef['risk_tier'],
            'tool_arguments' => $args,
            'status' => 'preview_pending_approval',
            'result_payload' => [
                'preview' => "Pending approval to execute [{$toolName}] with arguments: ".json_encode($args),
            ],
        ]);

        $this->audit->record('ai.action.previewed', 'ai_action_log', $log->id, null, ['tool' => $toolName, 'tier' => $toolDef['risk_tier']], [], $company->tenant_id, $company->id, $user);

        return $log;
    }

    public function approveAction(AiActionLog $log, User $approver, Company $company): AiActionLog
    {
        if ($log->status !== 'preview_pending_approval') {
            throw new DomainException('AI action is not awaiting approval.', 'INVALID_AI_STATE', 422);
        }

        $toolDef = $this->toolRegistry()[$log->tool_name] ?? null;
        if (! $toolDef || ! $this->permissions->can($approver, $toolDef['required_permission'], $company)) {
            throw new DomainException('Approver lacks required permission for this AI action.', 'AI_PERMISSION_DENIED', 403);
        }

        $result = DB::transaction(fn () => $this->executeTool($log->tool_name, $log->tool_arguments ?? [], $approver, $company));

        $log->update([
            'status' => 'executed',
            'result_payload' => $result,
            'approved_by' => $approver->id,
            'approved_at' => now(),
        ]);

        $this->audit->record('ai.action.approved_executed', 'ai_action_log', $log->id, null, ['tool' => $log->tool_name], [], $company->tenant_id, $company->id, $approver);

        return $log->fresh();
    }

    public function generateWorkflowDraft(string $description): array
    {
        $lower = mb_strtolower($description);
        $trigger = str_contains($lower, 'employee') || str_contains($lower, 'hired')
            ? 'employee.hired'
            : (str_contains($lower, 'invoice') ? 'invoice.overdue' : 'manual');

        return [
            'name' => 'AI Draft: '.mb_substr($description, 0, 60),
            'trigger_event' => $trigger,
            'nodes' => [
                ['id' => 'n1', 'type' => 'condition', 'label' => 'Verify company context active', 'config' => ['field' => 'status', 'equals' => 'active']],
                ['id' => 'n2', 'type' => 'send_notification', 'label' => 'Notify stakeholders', 'config' => ['title' => 'Workflow Triggered', 'body' => $description]],
                ['id' => 'n3', 'type' => 'create_task', 'label' => 'Create follow-up task', 'config' => ['title' => 'Follow up: '.mb_substr($description, 0, 50)]],
            ],
        ];
    }

    private function planToolFromPrompt(string $lower, string $raw): array
    {
        if (str_contains($lower, 'overdue') && str_contains($lower, 'invoice')) {
            return ['query_overdue_invoices', []];
        }
        if (str_contains($lower, 'low stock') || str_contains($lower, 'below minimum')) {
            return ['query_low_stock_items', []];
        }
        if (str_contains($lower, 'contract') && str_contains($lower, 'expir')) {
            return ['query_expiring_contracts', []];
        }
        if (str_contains($lower, 'financial') || str_contains($lower, 'profit') || str_contains($lower, 'sales summary') || str_contains($lower, 'revenue')) {
            return ['query_financial_summary', []];
        }
        if (str_contains($lower, 'crm') || str_contains($lower, 'pipeline') || str_contains($lower, 'opportunit') || str_contains($lower, 'lead')) {
            return ['query_crm_pipeline_summary', []];
        }
        if (str_contains($lower, 'grant') || str_contains($lower, 'donor')) {
            return ['query_grants_utilization', []];
        }
        if (str_contains($lower, 'draft') && str_contains($lower, 'invoice')) {
            $amount = '100.00';
            if (preg_match('/(\d+(?:\.\d{1,2})?)/', $raw, $m)) {
                $amount = $m[1];
            }
            $customerHint = null;
            if (preg_match('/for\s+([A-Za-z0-9][A-Za-z0-9\s\.\-&]{1,40}?)(?:\s+for\s+\d|\s+\$|\s*$)/i', $raw, $cm)) {
                $customerHint = trim($cm[1]);
            }

            return ['draft_customer_invoice', ['amount' => $amount, 'customer_name' => $customerHint, 'description' => 'AI Drafted Service Fee']];
        }
        if (str_contains($lower, 'create') && str_contains($lower, 'task')) {
            return ['create_project_task', ['title' => trim(preg_replace('/^create\s+(a\s+)?task\s*/i', '', $raw) ?: 'AI Follow-up Task')]];
        }

        return ['unknown', []];
    }

    private function executeTool(string $toolName, array $args, User $user, Company $company): array
    {
        return match ($toolName) {
            'query_overdue_invoices' => [
                'records' => Invoice::query()
                    ->withoutGlobalScopes()
                    ->where('company_id', $company->id)
                    ->whereIn('status', ['posted', 'partial'])
                    ->whereDate('due_date', '<', now()->toDateString())
                    ->get(['id', 'invoice_number', 'due_date', 'amount_due', 'currency_code'])
                    ->toArray(),
            ],
            'query_low_stock_items' => [
                'records' => $this->inventory->reorderProposals($company->id),
            ],
            'query_expiring_contracts' => [
                'records' => Employee::query()
                    ->withoutGlobalScopes()
                    ->where('company_id', $company->id)
                    ->whereNotNull('contract_end_date')
                    ->whereDate('contract_end_date', '<=', now()->addDays(45)->toDateString())
                    ->get(['id', 'employee_code', 'full_name', 'contract_end_date'])
                    ->toArray(),
            ],
            'query_financial_summary' => [
                'statements' => $this->accounting->financialStatements($company->id),
            ],
            'query_crm_pipeline_summary' => $this->execCrmSummary($company),
            'query_grants_utilization' => $this->execGrantsSummary($company),
            'create_project_task' => $this->execCreateTask($args, $user, $company),
            'draft_customer_invoice' => $this->execDraftCustomerInvoice($args, $user, $company),
            default => ['message' => 'Tool executed'],
        };
    }

    private function execDraftCustomerInvoice(array $args, User $user, Company $company): array
    {
        $query = Contact::query()->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('is_customer', true);

        $contact = null;
        if (! empty($args['customer_name'])) {
            $contact = (clone $query)->where('name', 'like', '%'.$args['customer_name'].'%')->first();
        }
        $contact ??= $query->first();

        if (! $contact) {
            throw new DomainException('No customer contact found in this company to draft an invoice.', 'NO_CUSTOMER_FOUND', 422);
        }

        $inv = $this->invoices->createInvoice(
            company: $company,
            contact: $contact,
            invoiceType: 'customer_invoice',
            lines: [[
                'description' => (string) ($args['description'] ?? 'AI Drafted Invoice'),
                'quantity' => '1',
                'unit_price' => (string) ($args['amount'] ?? '100.00'),
                'tax_rate_percent' => '0',
            ]],
            notes: 'Drafted by FunaOS AI Assistant',
            actor: $user,
            postImmediately: false,
        );

        return ['draft_invoice' => $inv->toArray()];
    }

    private function execCreateTask(array $args, User $user, Company $company): array
    {
        $project = Project::query()->withoutGlobalScopes()->where('company_id', $company->id)->first();
        if (! $project) {
            $project = Project::query()->create([
                'tenant_id' => $company->tenant_id,
                'company_id' => $company->id,
                'code' => 'AI-OPS',
                'name' => 'AI Assisted Operations',
                'manager_user_id' => $user->id,
                'status' => 'active',
            ]);
        }

        $task = ProjectTask::query()->create([
            'tenant_id' => $company->tenant_id,
            'company_id' => $company->id,
            'project_id' => $project->id,
            'title' => $args['title'] ?? 'AI Created Task',
            'stage' => 'todo',
            'priority' => 'medium',
            'assignee_user_id' => $user->id,
        ]);

        return ['created_task' => $task->toArray()];
    }

    private function execCrmSummary(Company $company): array
    {
        $leads = CrmLead::query()->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->get(['status', 'expected_revenue', 'probability']);

        $pipelineTotal = '0.000000';
        $weightedTotal = '0.000000';
        $openCount = 0;

        foreach ($leads as $l) {
            if ($l->status === 'open') {
                $openCount++;
                $rev = Decimal::normalize((string) ($l->expected_revenue ?? '0'));
                $pipelineTotal = Decimal::add($pipelineTotal, $rev);
                $weight = Decimal::div((string) ($l->probability ?? 0), '100');
                $weightedTotal = Decimal::add($weightedTotal, Decimal::mul($rev, $weight));
            }
        }

        return [
            'open_opportunities' => $openCount,
            'total_pipeline_revenue' => Decimal::round($pipelineTotal, 2),
            'weighted_forecast' => Decimal::round($weightedTotal, 2),
        ];
    }

    private function execGrantsSummary(Company $company): array
    {
        $grants = GrantProgram::query()->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->get(['grant_code', 'title', 'donor_name', 'total_awarded', 'total_disbursed', 'currency_code']);

        $awarded = '0.000000';
        $disbursed = '0.000000';

        foreach ($grants as $g) {
            $awarded = Decimal::add($awarded, (string) $g->total_awarded);
            $disbursed = Decimal::add($disbursed, (string) $g->total_disbursed);
        }

        return [
            'programs_count' => $grants->count(),
            'total_awarded' => Decimal::round($awarded, 2),
            'total_disbursed' => Decimal::round($disbursed, 2),
            'total_remaining' => Decimal::round(Decimal::sub($awarded, $disbursed), 2),
        ];
    }
}

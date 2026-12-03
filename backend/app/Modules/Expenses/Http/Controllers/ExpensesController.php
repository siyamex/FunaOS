<?php

namespace App\Modules\Expenses\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Decimal;
use App\Core\Shared\DomainEventDispatcher;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\Expenses\Models\ExpenseClaim;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpensesController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly AccountingService $accounting,
        private readonly AuditLogService $audit,
        private readonly DomainEventDispatcher $events,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->ensureEnabled();

        $query = ExpenseClaim::query()->orderByDesc('created_at');
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($category = $request->query('category')) {
            $query->where('category', $category);
        }

        return response()->json([
            'data' => $query->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'category' => ['required', 'in:travel,meals,supplies,software,utilities'],
            'description' => ['required', 'string', 'max:255'],
            'expense_date' => ['nullable', 'date'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'project_id' => ['nullable', 'uuid'],
            'receipt_ref' => ['nullable', 'string', 'max:255'],
        ]);

        $company = $this->context->company();
        $seq = ExpenseClaim::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;

        $claim = ExpenseClaim::query()->create([
            'claim_number' => sprintf('EXP-%s-%05d', now()->format('Y'), $seq),
            'user_id' => $request->user()->id,
            'category' => $data['category'],
            'project_id' => $data['project_id'] ?? null,
            'description' => $data['description'],
            'receipt_ref' => $data['receipt_ref'] ?? null,
            'expense_date' => $data['expense_date'] ?? now()->toDateString(),
            'amount' => Decimal::normalize((string) $data['amount']),
            'currency_code' => $company->currency_code,
            'status' => 'submitted',
        ]);

        return response()->json(['data' => $claim], 201);
    }

    public function approveAndPost(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $claim = ExpenseClaim::query()->findOrFail($id);
        if ($claim->status !== 'submitted') {
            throw new DomainException('Expense claim is already processed.', 'INVALID_EXPENSE_STATE', 422);
        }

        $company = $this->context->company();
        $this->accounting->ensureDefaultCoa($company);

        $expAccount = Account::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', '6000')->firstOrFail();
        $bankAccount = Account::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', '1010')->firstOrFail();
        $journal = Journal::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'BNK')->firstOrFail();

        $je = DB::transaction(function () use ($claim, $company, $expAccount, $bankAccount, $journal, $request) {
            $je = $this->accounting->createAndPostEntry(
                company: $company,
                journal: $journal,
                entryDate: $claim->expense_date->format('Y-m-d'),
                lines: [
                    ['account_id' => $expAccount->id, 'description' => "Expense {$claim->claim_number}: {$claim->description}", 'debit' => $claim->amount, 'credit' => '0'],
                    ['account_id' => $bankAccount->id, 'description' => "Reimbursement {$claim->claim_number}", 'debit' => '0', 'credit' => $claim->amount],
                ],
                reference: $claim->claim_number,
                sourceType: 'expense_claim',
                sourceId: $claim->id,
                actor: $request->user(),
            );

            $claim->update([
                'status' => 'posted',
                'journal_entry_id' => $je->id,
                'approved_by' => $request->user()->id,
            ]);

            $this->audit->record('expenses.claim.posted', 'expense_claim', $claim->id, null, ['amount' => $claim->amount, 'journal_entry' => $je->entry_number]);

            return $je;
        });

        $this->events->dispatch('expense.posted', [
            'id' => $claim->id,
            'claim_number' => $claim->claim_number,
            'amount' => (string) $claim->amount,
            'category' => $claim->category,
        ], $company, $request->user());

        return response()->json(['data' => $claim->fresh(), 'journal_entry' => $je]);
    }

    public function reject(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $claim = ExpenseClaim::query()->findOrFail($id);
        if ($claim->status !== 'submitted') {
            throw new DomainException('Only submitted expense claims can be rejected.', 'INVALID_EXPENSE_STATE', 422);
        }

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $claim->update([
            'status' => 'rejected',
            'approved_by' => $request->user()->id,
        ]);

        $this->audit->record('expenses.claim.rejected', 'expense_claim', $claim->id, null, [
            'claim_number' => $claim->claim_number,
            'reason' => $data['reason'] ?? 'Rejected by reviewer',
        ]);

        return response()->json(['data' => $claim->fresh()]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'status' => ['nullable', 'in:submitted,posted,rejected'],
            'category' => ['nullable', 'in:travel,meals,supplies,software,utilities'],
        ]);

        $query = ExpenseClaim::query()->orderByDesc('expense_date')->orderByDesc('created_at');
        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }
        if (! empty($data['category'])) {
            $query->where('category', $data['category']);
        }

        $claims = $query->limit(2000)->get();
        $rows = $claims->map(fn (ExpenseClaim $c) => [
            $c->claim_number,
            $c->expense_date?->toDateString() ?? '',
            $c->category,
            $c->status,
            Decimal::round((string) $c->amount, 2),
            $c->currency_code,
            $c->description,
        ])->all();

        $this->audit->record('expenses.claims.exported', 'expense_claim', null, null, [
            'row_count' => count($rows),
            'filters' => array_filter($data),
        ]);

        return CsvExport::streamDownload(
            'expense-claims-'.now()->format('Y-m-d').'.csv',
            ['Claim #', 'Expense Date', 'Category', 'Status', 'Amount', 'Currency', 'Description'],
            $rows,
        );
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'expenses')) {
            throw new DomainException('Expenses module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

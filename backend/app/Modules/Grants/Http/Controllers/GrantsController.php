<?php

namespace App\Modules\Grants\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\Grants\Models\GrantBudgetLine;
use App\Modules\Grants\Models\GrantDisbursement;
use App\Modules\Grants\Models\GrantProgram;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GrantsController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly AuditLogService $audit,
        private readonly AccountingService $accounting,
    ) {}

    public function overview(): JsonResponse
    {
        $this->ensureEnabled();

        $programs = GrantProgram::query()->with(['disbursements', 'budgetLines'])->orderByDesc('created_at')->get()->map(function (GrantProgram $p) {
            return [
                ...$p->toArray(),
                'remaining_balance' => Decimal::normalize(Decimal::sub((string) $p->total_awarded, (string) $p->total_disbursed)),
            ];
        });

        return response()->json(['data' => $programs]);
    }

    public function storeBudgetLine(Request $request, string $programId): JsonResponse
    {
        $this->ensureEnabled();
        $program = GrantProgram::query()->findOrFail($programId);
        $data = $request->validate([
            'category' => ['required', 'string', 'max:120'],
            'allocated_amount' => ['required', 'numeric', 'gt:0'],
        ]);

        $line = GrantBudgetLine::query()->create([
            'grant_program_id' => $program->id,
            'category' => $data['category'],
            'allocated_amount' => Decimal::normalize((string) $data['allocated_amount']),
            'spent_amount' => Decimal::normalize('0'),
        ]);

        return response()->json(['data' => $line], 201);
    }

    public function storeProgram(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'grant_code' => ['required', 'string', 'max:40'],
            'title' => ['required', 'string', 'max:255'],
            'donor_name' => ['required', 'string', 'max:255'],
            'total_awarded' => ['required', 'numeric', 'gt:0'],
            'currency_code' => ['nullable', 'string', 'size:3'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date'],
            'restricted' => ['boolean'],
        ]);

        $program = GrantProgram::query()->create([
            ...$data,
            'grant_code' => strtoupper(trim($data['grant_code'])),
            'total_awarded' => Decimal::normalize((string) $data['total_awarded']),
            'total_disbursed' => Decimal::normalize('0'),
            'currency_code' => strtoupper($data['currency_code'] ?? $this->context->company()->currency_code),
            'restricted' => $data['restricted'] ?? true,
            'status' => 'active',
        ]);

        $this->audit->record('grants.program.created', 'grant_program', $program->id, null, ['grant_code' => $program->grant_code]);

        return response()->json(['data' => $program->load('disbursements')], 201);
    }

    public function storeDisbursement(Request $request, string $programId): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'purpose' => ['required', 'string', 'max:255'],
            'beneficiary_name' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'disbursed_date' => ['nullable', 'date'],
            'reference_code' => ['nullable', 'string', 'max:64'],
            'budget_line_id' => ['nullable', 'uuid'],
            'post_to_gl' => ['boolean'],
        ]);

        $company = $this->context->company();

        $disbursement = DB::transaction(function () use ($programId, $data, $company, $request) {
            /** @var GrantProgram $program */
            $program = GrantProgram::query()->lockForUpdate()->findOrFail($programId);
            if ($program->status !== 'active') {
                throw new DomainException(
                    'Grant program is paused or closed and cannot accept new disbursements.',
                    'GRANT_NOT_ACTIVE',
                    422,
                );
            }
            $amount = Decimal::normalize((string) $data['amount']);
            $nextDisbursed = Decimal::add((string) $program->total_disbursed, $amount);

            if ($program->restricted && Decimal::comp($nextDisbursed, (string) $program->total_awarded) > 0) {
                throw new DomainException(
                    'Disbursement exceeds remaining balance on restricted grant.',
                    'GRANT_FUNDS_EXCEEDED',
                    422,
                );
            }

            $budgetLine = null;
            if (! empty($data['budget_line_id'])) {
                $budgetLine = GrantBudgetLine::query()
                    ->where('grant_program_id', $program->id)
                    ->lockForUpdate()
                    ->findOrFail($data['budget_line_id']);
                $nextLineSpent = Decimal::add((string) $budgetLine->spent_amount, $amount);
                if ($program->restricted && Decimal::comp($nextLineSpent, (string) $budgetLine->allocated_amount) > 0) {
                    throw new DomainException("Disbursement exceeds budget line [{$budgetLine->category}] allocation.", 'BUDGET_LINE_EXCEEDED', 422);
                }
            }

            $jeId = null;
            if (! empty($data['post_to_gl'])) {
                $this->accounting->ensureDefaultCoa($company);
                $expAccount = Account::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', '6000')->firstOrFail();
                $bankAccount = Account::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', '1010')->firstOrFail();
                $journal = Journal::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'BNK')->firstOrFail();
                $je = $this->accounting->createAndPostEntry(
                    company: $company,
                    journal: $journal,
                    entryDate: $data['disbursed_date'] ?? now()->toDateString(),
                    lines: [
                        ['account_id' => $expAccount->id, 'description' => "Grant {$program->grant_code}: {$data['purpose']}", 'debit' => $amount, 'credit' => '0'],
                        ['account_id' => $bankAccount->id, 'description' => "Beneficiary: {$data['beneficiary_name']}", 'debit' => '0', 'credit' => $amount],
                    ],
                    reference: $data['reference_code'] ?? $program->grant_code,
                    sourceType: 'grant_disbursement',
                    sourceId: $program->id,
                    actor: $request->user(),
                );
                $jeId = $je->id;
            }

            $item = GrantDisbursement::query()->create([
                'grant_program_id' => $program->id,
                'budget_line_id' => $budgetLine?->id,
                'purpose' => $data['purpose'],
                'beneficiary_name' => $data['beneficiary_name'],
                'amount' => $amount,
                'disbursed_date' => $data['disbursed_date'] ?? now()->toDateString(),
                'reference_code' => $data['reference_code'] ?? null,
                'journal_entry_id' => $jeId,
            ]);

            if ($budgetLine) {
                $budgetLine->update(['spent_amount' => Decimal::add((string) $budgetLine->spent_amount, $amount)]);
            }
            $program->update(['total_disbursed' => $nextDisbursed]);

            return $item;
        });

        $this->audit->record('grants.disbursed', 'grant_disbursement', $disbursement->id, null, ['amount' => $disbursement->amount]);

        return response()->json(['data' => $disbursement], 201);
    }

    public function updateStatus(Request $request, string $programId): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'status' => ['required', 'in:active,paused,closed'],
        ]);

        $program = GrantProgram::query()->findOrFail($programId);
        $previous = $program->status;
        $program->update(['status' => $data['status']]);

        $this->audit->record('grants.program.status_updated', 'grant_program', $program->id, ['status' => $previous], ['status' => $program->status]);

        $fresh = $program->fresh()->load('disbursements');

        return response()->json([
            'data' => [
                ...$fresh->toArray(),
                'remaining_balance' => Decimal::normalize(Decimal::sub((string) $fresh->total_awarded, (string) $fresh->total_disbursed)),
            ],
        ]);
    }

    public function exportCsv(): StreamedResponse
    {
        $this->ensureEnabled();
        $programs = GrantProgram::query()->orderByDesc('created_at')->get();

        $rows = $programs->map(function (GrantProgram $p) {
            $awarded = (string) $p->total_awarded;
            $disbursed = (string) $p->total_disbursed;
            $remaining = Decimal::sub($awarded, $disbursed);
            $util = Decimal::comp($awarded, '0') > 0
                ? Decimal::round(Decimal::mul(Decimal::div($disbursed, $awarded), '100'), 2)
                : '0.00';

            return [
                $p->grant_code,
                $p->title,
                $p->donor_name,
                $p->restricted ? 'restricted' : 'unrestricted',
                $p->status,
                $p->currency_code,
                Decimal::round($awarded, 2),
                Decimal::round($disbursed, 2),
                Decimal::round($remaining, 2),
                $util,
            ];
        })->all();

        $this->audit->record('grants.programs.exported', 'grant_program', null, null, [
            'row_count' => count($rows),
        ]);

        return CsvExport::streamDownload(
            'grants-donor-report-'.now()->format('Y-m-d').'.csv',
            ['Grant Code', 'Title', 'Donor', 'Restriction', 'Status', 'Currency', 'Total Awarded', 'Total Disbursed', 'Remaining Balance', 'Utilization %'],
            $rows,
        );
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'grants')) {
            throw new DomainException('NGO Grants module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

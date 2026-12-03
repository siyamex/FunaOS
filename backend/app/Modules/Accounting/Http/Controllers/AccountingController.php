<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\BankStatementLine;
use App\Modules\Accounting\Models\Budget;
use App\Modules\Accounting\Models\CurrencyRate;
use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Accounting\Models\FixedAsset;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Accounting\Models\RecurringJournal;
use App\Modules\Accounting\Services\AccountingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountingController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly AccountingService $accounting,
        private readonly AuditLogService $audit,
    ) {}

    public function overview(): JsonResponse
    {
        $this->ensureEnabled();
        $company = $this->context->company();
        $this->accounting->ensureDefaultCoa($company);

        return response()->json([
            'data' => [
                'accounts' => Account::query()->orderBy('code')->get(),
                'journals' => Journal::query()->with('defaultAccount:id,code,name')->orderBy('code')->get(),
                'fiscal_periods' => FiscalPeriod::query()->orderByDesc('start_date')->get(),
                'entries' => JournalEntry::query()->with(['journal:id,code,name', 'lines.account:id,code,name'])->orderByDesc('created_at')->limit(50)->get(),
                'payments' => Payment::query()->with('contact:id,name')->orderByDesc('created_at')->limit(30)->get(),
                'bank_statement_lines' => BankStatementLine::query()->with('matchedPayment:id,payment_number,amount')->orderByDesc('transaction_date')->get(),
                'fixed_assets' => FixedAsset::query()->orderBy('asset_code')->get(),
                'recurring_journals' => RecurringJournal::query()->with('journal:id,code,name')->orderBy('name')->get(),
                'currency_rates' => CurrencyRate::query()->orderByDesc('effective_date')->get(),
                'budgets' => $this->budgetsWithVariance($company->id),
                'aging' => [
                    'receivables' => $this->accounting->agingSummary($company->id, 'customer_invoice'),
                    'payables' => $this->accounting->agingSummary($company->id, 'supplier_bill'),
                ],
                'statements' => $this->accounting->financialStatements($company->id),
            ],
        ]);
    }

    public function exportTrialBalanceCsv(): StreamedResponse
    {
        $this->ensureEnabled();
        $company = $this->context->company();
        $this->accounting->ensureDefaultCoa($company);

        $tb = $this->accounting->financialStatements($company->id)['trial_balance'];
        $rows = array_map(fn (array $r) => [
            $r['code'],
            $r['name'],
            $r['type'],
            Decimal::round((string) $r['debit'], 2),
            Decimal::round((string) $r['credit'], 2),
            Decimal::round(Decimal::sub((string) $r['debit'], (string) $r['credit']), 2),
        ], $tb['rows']);

        $rows[] = [
            'TOTAL',
            'Trial Balance Totals',
            $tb['is_balanced'] ? 'balanced' : 'unbalanced',
            Decimal::round((string) $tb['total_debit'], 2),
            Decimal::round((string) $tb['total_credit'], 2),
            Decimal::round(Decimal::sub((string) $tb['total_debit'], (string) $tb['total_credit']), 2),
        ];

        $this->audit->record('accounting.trial_balance.exported', 'accounting', null, null, [
            'row_count' => count($tb['rows']),
            'is_balanced' => $tb['is_balanced'],
        ]);

        return CsvExport::streamDownload(
            'trial-balance-'.now()->format('Y-m-d').'.csv',
            ['Account Code', 'Account Name', 'Type', 'Debit', 'Credit', 'Net Balance'],
            $rows,
        );
    }

    public function exportGeneralLedgerCsv(Request $request): StreamedResponse
    {
        $this->ensureEnabled();

        $query = JournalEntry::query()
            ->with(['journal:id,code,name', 'lines.account:id,code,name'])
            ->orderByDesc('entry_date')
            ->orderByDesc('created_at');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $entries = $query->limit(500)->get();
        $rows = [];

        foreach ($entries as $entry) {
            foreach ($entry->lines as $line) {
                $rows[] = [
                    $entry->entry_number,
                    $entry->entry_date?->toDateString() ?? '',
                    $entry->status,
                    $entry->journal?->code ?? '',
                    $entry->reference ?? '',
                    $line->account?->code ?? '',
                    $line->account?->name ?? '',
                    $line->description ?? '',
                    Decimal::round((string) $line->debit, 2),
                    Decimal::round((string) $line->credit, 2),
                ];
            }
        }

        $this->audit->record('accounting.general_ledger.exported', 'accounting', null, null, [
            'entry_count' => $entries->count(),
            'line_count' => count($rows),
        ]);

        return CsvExport::streamDownload(
            'general-ledger-'.now()->format('Y-m-d').'.csv',
            ['Entry #', 'Entry Date', 'Status', 'Journal', 'Reference', 'Account Code', 'Account Name', 'Description', 'Debit', 'Credit'],
            $rows,
        );
    }

    public function storeBudget(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'account_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:255'],
            'budget_amount' => ['required', 'numeric', 'gt:0'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ]);

        $account = Account::query()->findOrFail($data['account_id']);
        $budget = Budget::query()->create([
            'account_id' => $account->id,
            'name' => $data['name'],
            'budget_amount' => Decimal::normalize((string) $data['budget_amount']),
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
        ]);

        return response()->json(['data' => $budget->load('account:id,code,name,type')], 201);
    }

    private function budgetsWithVariance(string $companyId): array
    {
        return Budget::query()
            ->with('account:id,code,name,type')
            ->orderByDesc('start_date')
            ->get()
            ->map(function (Budget $b) use ($companyId) {
                $lines = JournalEntryLine::query()
                    ->join('journal_entries', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
                    ->where('journal_entries.company_id', $companyId)
                    ->where('journal_entries.status', 'posted')
                    ->where('journal_entry_lines.account_id', $b->account_id)
                    ->whereDate('journal_entries.entry_date', '>=', $b->start_date->toDateString())
                    ->whereDate('journal_entries.entry_date', '<=', $b->end_date->toDateString())
                    ->get(['journal_entry_lines.debit', 'journal_entry_lines.credit']);

                $actual = '0.000000';
                $isCreditNormal = in_array($b->account?->type, ['revenue', 'liability', 'equity'], true);

                foreach ($lines as $line) {
                    $delta = $isCreditNormal
                        ? Decimal::sub((string) $line->credit, (string) $line->debit)
                        : Decimal::sub((string) $line->debit, (string) $line->credit);
                    $actual = Decimal::add($actual, $delta);
                }

                $variance = Decimal::sub((string) $b->budget_amount, $actual);
                $util = Decimal::comp((string) $b->budget_amount, '0') > 0
                    ? Decimal::round(Decimal::mul(Decimal::div($actual, (string) $b->budget_amount), '100'), 2)
                    : '0.00';

                return [
                    'id' => $b->id,
                    'name' => $b->name,
                    'account_id' => $b->account_id,
                    'account' => $b->account,
                    'start_date' => $b->start_date->toDateString(),
                    'end_date' => $b->end_date->toDateString(),
                    'budget_amount' => $b->budget_amount,
                    'actual_amount' => Decimal::round($actual, 2),
                    'variance_amount' => Decimal::round($variance, 2),
                    'utilization_percent' => $util,
                ];
            })
            ->all();
    }

    public function storeCurrencyRate(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'from_currency' => ['required', 'string', 'size:3'],
            'to_currency' => ['required', 'string', 'size:3'],
            'rate' => ['required', 'numeric', 'gt:0'],
            'effective_date' => ['nullable', 'date'],
        ]);

        $rate = CurrencyRate::query()->updateOrCreate(
            [
                'company_id' => $this->context->companyId(),
                'from_currency' => strtoupper($data['from_currency']),
                'to_currency' => strtoupper($data['to_currency']),
                'effective_date' => $data['effective_date'] ?? now()->toDateString(),
            ],
            [
                'rate' => Decimal::normalize((string) $data['rate']),
            ],
        );

        return response()->json(['data' => $rate], 201);
    }

    public function storeAccount(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:asset,liability,equity,revenue,expense'],
            'sub_type' => ['nullable', 'string', 'max:64'],
            'is_reconcilable' => ['boolean'],
        ]);

        if (Account::query()->where('code', $data['code'])->exists()) {
            throw new DomainException("Account code [{$data['code']}] already exists.", 'DUPLICATE_ACCOUNT', 422);
        }

        $account = Account::query()->create([
            ...$data,
            'currency_code' => $this->context->company()->currency_code,
            'is_system' => false,
            'is_active' => true,
        ]);

        $this->audit->record('accounting.account.created', 'account', $account->id, null, ['code' => $account->code, 'name' => $account->name]);

        return response()->json(['data' => $account], 201);
    }

    public function storeEntry(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'journal_id' => ['required', 'uuid'],
            'entry_date' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:255'],
            'post_immediately' => ['boolean'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'uuid'],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.debit' => ['required', 'numeric', 'min:0'],
            'lines.*.credit' => ['required', 'numeric', 'min:0'],
        ]);

        $journal = Journal::query()->findOrFail($data['journal_id']);
        $entry = $this->accounting->createAndPostEntry(
            company: $this->context->company(),
            journal: $journal,
            entryDate: $data['entry_date'],
            lines: $data['lines'],
            reference: $data['reference'] ?? null,
            actor: $request->user(),
            postImmediately: (bool) ($data['post_immediately'] ?? true),
        );

        return response()->json(['data' => $entry], 201);
    }

    public function reverseEntry(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $entry = JournalEntry::query()->findOrFail($id);
        $data = $request->validate([
            'reversal_date' => ['nullable', 'date'],
        ]);

        $reversal = $this->accounting->reverseEntry(
            original: $entry,
            company: $this->context->company(),
            reversalDate: $data['reversal_date'] ?? now()->toDateString(),
            actor: $request->user(),
        );

        return response()->json(['data' => $reversal], 201);
    }

    public function closePeriod(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $period = FiscalPeriod::query()->findOrFail($id);
        $period->update([
            'status' => 'closed',
            'closed_by' => $request->user()->id,
            'closed_at' => now(),
        ]);

        $this->audit->record('accounting.period.closed', 'fiscal_period', $period->id, null, ['name' => $period->name]);

        return response()->json(['data' => $period->fresh()]);
    }

    public function storeBankLine(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'journal_id' => ['nullable', 'uuid'],
            'transaction_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'not_in:0'],
        ]);

        $journal = ! empty($data['journal_id'])
            ? Journal::query()->findOrFail($data['journal_id'])
            : Journal::query()->where('code', 'BNK')->firstOrFail();

        $line = BankStatementLine::query()->create([
            'journal_id' => $journal->id,
            'transaction_date' => $data['transaction_date'],
            'description' => $data['description'],
            'reference' => $data['reference'] ?? null,
            'amount' => Decimal::normalize((string) $data['amount']),
            'is_reconciled' => false,
        ]);

        return response()->json(['data' => $line], 201);
    }

    public function reconcileBankLine(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $line = BankStatementLine::query()->findOrFail($id);
        $data = $request->validate(['payment_id' => ['required', 'uuid']]);
        $payment = Payment::query()->findOrFail($data['payment_id']);

        return response()->json([
            'data' => $this->accounting->reconcileBankLine($line, $payment, $request->user()),
        ]);
    }

    public function importBankStatements(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'journal_id' => ['nullable', 'uuid'],
            'csv' => ['nullable', 'string', 'max:500000'],
            'lines' => ['nullable', 'array', 'max:500'],
            'lines.*.transaction_date' => ['required_with:lines', 'date'],
            'lines.*.description' => ['required_with:lines', 'string', 'max:255'],
            'lines.*.reference' => ['nullable', 'string', 'max:120'],
            'lines.*.amount' => ['required_with:lines', 'numeric', 'not_in:0'],
            'auto_match' => ['boolean'],
        ]);

        $rows = $data['lines'] ?? [];
        if (! empty($data['csv'])) {
            $rows = array_merge($rows, $this->parseBankCsv($data['csv']));
        }

        if (count($rows) === 0) {
            throw new DomainException('Provide at least one valid bank statement row or CSV line.', 'EMPTY_BANK_IMPORT', 422);
        }

        $journal = ! empty($data['journal_id'])
            ? Journal::query()->findOrFail($data['journal_id'])
            : Journal::query()->where('code', 'BNK')->firstOrFail();

        $result = $this->accounting->importBankStatements(
            company: $this->context->company(),
            journal: $journal,
            rows: $rows,
            autoMatch: (bool) ($data['auto_match'] ?? true),
            actor: $request->user(),
        );

        return response()->json(['data' => $result], 201);
    }

    public function autoMatchBankStatements(Request $request): JsonResponse
    {
        $this->ensureEnabled();

        return response()->json([
            'data' => $this->accounting->autoMatchBankStatements(
                $this->context->company()->id,
                $request->user(),
            ),
        ]);
    }

    /**
     * @return array<int, array{transaction_date: string, description: string, reference: ?string, amount: string}>
     */
    private function parseBankCsv(string $csv): array
    {
        $rawLines = preg_split('/\r\n|\r|\n/', trim($csv)) ?: [];
        $parsed = [];
        foreach ($rawLines as $idx => $raw) {
            if (trim($raw) === '') {
                continue;
            }
            $cols = array_map('trim', str_getcsv($raw));
            if ($idx === 0 && isset($cols[0]) && str_contains(strtolower($cols[0]), 'date')) {
                continue;
            }
            if (count($cols) < 3) {
                continue;
            }
            // Supports either 4 columns (date, description, reference, amount) or 3 columns (date, description, amount)
            if (count($cols) >= 4) {
                [$date, $desc, $ref, $amt] = [$cols[0], $cols[1], $cols[2], $cols[3]];
            } else {
                [$date, $desc, $amt] = [$cols[0], $cols[1], $cols[2]];
                $ref = null;
            }
            if ($date === '' || ! is_numeric($amt) || Decimal::comp((string) $amt, '0') === 0) {
                continue;
            }
            $parsed[] = [
                'transaction_date' => $date,
                'description' => $desc !== '' ? $desc : 'Bank CSV transaction',
                'reference' => $ref ?: null,
                'amount' => (string) $amt,
            ];
        }

        return $parsed;
    }

    public function storeAsset(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'asset_code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:255'],
            'acquisition_date' => ['required', 'date'],
            'acquisition_cost' => ['required', 'numeric', 'gt:0'],
            'salvage_value' => ['nullable', 'numeric', 'min:0'],
            'useful_life_months' => ['required', 'integer', 'min:1', 'max:600'],
        ]);

        $asset = FixedAsset::query()->create([
            'asset_code' => strtoupper($data['asset_code']),
            'name' => $data['name'],
            'acquisition_date' => $data['acquisition_date'],
            'acquisition_cost' => Decimal::normalize((string) $data['acquisition_cost']),
            'salvage_value' => Decimal::normalize((string) ($data['salvage_value'] ?? '0')),
            'useful_life_months' => $data['useful_life_months'],
            'accumulated_depreciation' => '0.000000',
            'status' => 'active',
        ]);

        return response()->json(['data' => $asset], 201);
    }

    public function depreciateAllAssets(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate(['entry_date' => ['nullable', 'date']]);

        $summary = $this->accounting->depreciateAllActiveAssets(
            $this->context->company(),
            $data['entry_date'] ?? now()->toDateString(),
            $request->user(),
        );

        return response()->json(['data' => $summary]);
    }

    public function depreciateAsset(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $asset = FixedAsset::query()->findOrFail($id);
        $data = $request->validate(['entry_date' => ['nullable', 'date']]);

        $je = $this->accounting->depreciateAsset(
            $asset,
            $this->context->company(),
            $data['entry_date'] ?? now()->toDateString(),
            $request->user(),
        );

        return response()->json(['data' => ['journal_entry' => $je, 'asset' => $asset->fresh()]]);
    }

    public function disposeAsset(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $asset = FixedAsset::query()->findOrFail($id);
        $data = $request->validate(['disposal_amount' => ['required', 'numeric', 'min:0']]);

        $updated = $this->accounting->disposeFixedAsset(
            $asset,
            $this->context->company(),
            (string) $data['disposal_amount'],
            $request->user(),
        );

        return response()->json(['data' => $updated]);
    }

    public function storeRecurringJournal(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'journal_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:255'],
            'frequency' => ['required', 'in:monthly,quarterly,annual'],
            'next_run_date' => ['required', 'date'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'uuid'],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.debit' => ['required', 'numeric', 'min:0'],
            'lines.*.credit' => ['required', 'numeric', 'min:0'],
        ]);

        Journal::query()->findOrFail($data['journal_id']);
        $rj = RecurringJournal::query()->create([
            'journal_id' => $data['journal_id'],
            'name' => $data['name'],
            'frequency' => $data['frequency'],
            'next_run_date' => $data['next_run_date'],
            'lines' => $data['lines'],
            'is_active' => true,
        ]);

        return response()->json(['data' => $rj->load('journal:id,code,name')], 201);
    }

    public function runRecurringJournal(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $rj = RecurringJournal::query()->findOrFail($id);
        $je = $this->accounting->runRecurringJournal($rj, $this->context->company(), $request->user());

        return response()->json(['data' => ['journal_entry' => $je, 'recurring_journal' => $rj->fresh()->load('journal:id,code,name')]]);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'accounting')) {
            throw new DomainException('Accounting module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

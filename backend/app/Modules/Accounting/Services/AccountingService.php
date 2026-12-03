<?php

namespace App\Modules\Accounting\Services;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\Models\Company;
use App\Models\User;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\BankStatementLine;
use App\Modules\Accounting\Models\CurrencyRate;
use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Accounting\Models\FixedAsset;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Accounting\Models\RecurringJournal;
use App\Modules\Invoicing\Models\Invoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Genuine double-entry accounting engine using BCmath fixed-precision decimals,
 * immutable posted journal entries, reversals, fiscal-period locks, and statements.
 */
final class AccountingService
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function ensureDefaultCoa(Company $company): void
    {
        $accounts = [
            ['code' => '1010', 'name' => 'Operating Bank Account', 'type' => 'asset', 'sub_type' => 'bank', 'reconcilable' => true],
            ['code' => '1020', 'name' => 'Petty Cash', 'type' => 'asset', 'sub_type' => 'cash', 'reconcilable' => true],
            ['code' => '1100', 'name' => 'Accounts Receivable', 'type' => 'asset', 'sub_type' => 'receivable', 'reconcilable' => true],
            ['code' => '1200', 'name' => 'Inventory Asset', 'type' => 'asset', 'sub_type' => 'inventory', 'reconcilable' => false],
            ['code' => '1500', 'name' => 'Fixed Assets', 'type' => 'asset', 'sub_type' => 'fixed_asset', 'reconcilable' => false],
            ['code' => '1510', 'name' => 'Accumulated Depreciation', 'type' => 'asset', 'sub_type' => 'accum_depreciation', 'reconcilable' => false],
            ['code' => '2000', 'name' => 'Accounts Payable', 'type' => 'liability', 'sub_type' => 'payable', 'reconcilable' => true],
            ['code' => '2100', 'name' => 'Sales Tax Payable', 'type' => 'liability', 'sub_type' => 'tax', 'reconcilable' => false],
            ['code' => '3000', 'name' => 'Owner Equity / Retained Earnings', 'type' => 'equity', 'sub_type' => 'equity', 'reconcilable' => false],
            ['code' => '4000', 'name' => 'Product & Service Revenue', 'type' => 'revenue', 'sub_type' => 'revenue', 'reconcilable' => false],
            ['code' => '5000', 'name' => 'Cost of Goods Sold', 'type' => 'expense', 'sub_type' => 'cogs', 'reconcilable' => false],
            ['code' => '6000', 'name' => 'Operating & Purchase Expenses', 'type' => 'expense', 'sub_type' => 'expense', 'reconcilable' => false],
            ['code' => '6100', 'name' => 'Depreciation Expense', 'type' => 'expense', 'sub_type' => 'depreciation', 'reconcilable' => false],
        ];

        $byCode = [];
        foreach ($accounts as $acc) {
            $byCode[$acc['code']] = Account::query()->withoutGlobalScopes()->firstOrCreate(
                ['company_id' => $company->id, 'code' => $acc['code']],
                [
                    'tenant_id' => $company->tenant_id,
                    'name' => $acc['name'],
                    'type' => $acc['type'],
                    'sub_type' => $acc['sub_type'],
                    'currency_code' => $company->currency_code,
                    'is_reconcilable' => $acc['reconcilable'],
                    'is_system' => true,
                    'is_active' => true,
                ],
            );
        }

        $journals = [
            ['code' => 'SAL', 'name' => 'Customer Sales Journal', 'type' => 'sales', 'acc' => '4000'],
            ['code' => 'PUR', 'name' => 'Vendor Bills Journal', 'type' => 'purchase', 'acc' => '6000'],
            ['code' => 'BNK', 'name' => 'Main Bank Journal', 'type' => 'bank', 'acc' => '1010'],
            ['code' => 'CSH', 'name' => 'Cash Journal', 'type' => 'cash', 'acc' => '1020'],
            ['code' => 'GEN', 'name' => 'General Ledger Journal', 'type' => 'general', 'acc' => null],
        ];

        foreach ($journals as $j) {
            Journal::query()->withoutGlobalScopes()->firstOrCreate(
                ['company_id' => $company->id, 'code' => $j['code']],
                [
                    'tenant_id' => $company->tenant_id,
                    'name' => $j['name'],
                    'type' => $j['type'],
                    'default_account_id' => $j['acc'] ? $byCode[$j['acc']]->id : null,
                ],
            );
        }

        // Open current fiscal year period if none exists
        $year = now()->format('Y');
        FiscalPeriod::query()->withoutGlobalScopes()->firstOrCreate(
            ['company_id' => $company->id, 'name' => "FY{$year}"],
            [
                'tenant_id' => $company->tenant_id,
                'start_date' => "{$year}-01-01",
                'end_date' => "{$year}-12-31",
                'status' => 'open',
            ],
        );
    }

    /**
     * Creates and optionally posts a balanced double-entry journal entry inside an ACID transaction.
     *
     * @param  list<array{account_id: string, description: string, debit: string|int, credit: string|int, contact_id?: string|null, cost_center?: string|null}>  $lines
     */
    public function createAndPostEntry(
        Company $company,
        Journal $journal,
        string $entryDate,
        array $lines,
        ?string $reference = null,
        ?string $sourceType = null,
        ?string $sourceId = null,
        ?User $actor = null,
        bool $postImmediately = true,
        ?string $reversedEntryId = null,
    ): JournalEntry {
        if (count($lines) < 2) {
            throw new DomainException('A double-entry journal must contain at least 2 lines.', 'INVALID_JOURNAL_LINES', 422);
        }

        $totalDebit = '0.000000';
        $totalCredit = '0.000000';
        $normalizedLines = [];

        foreach ($lines as $line) {
            $debit = Decimal::normalize($line['debit'] ?? '0');
            $credit = Decimal::normalize($line['credit'] ?? '0');

            if (Decimal::comp($debit, '0') < 0 || Decimal::comp($credit, '0') < 0) {
                throw new DomainException('Debit and credit amounts must be non-negative.', 'NEGATIVE_LINE_AMOUNT', 422);
            }
            if (Decimal::comp($debit, '0') > 0 && Decimal::comp($credit, '0') > 0) {
                throw new DomainException('A single journal line cannot have both debit and credit.', 'DUAL_SIDED_LINE', 422);
            }
            if (Decimal::comp($debit, '0') === 0 && Decimal::comp($credit, '0') === 0) {
                continue;
            }

            $totalDebit = Decimal::add($totalDebit, $debit);
            $totalCredit = Decimal::add($totalCredit, $credit);
            $normalizedLines[] = [
                'account_id' => $line['account_id'],
                'contact_id' => $line['contact_id'] ?? null,
                'description' => $line['description'],
                'debit' => $debit,
                'credit' => $credit,
                'cost_center' => $line['cost_center'] ?? null,
            ];
        }

        if ($postImmediately) {
            $this->assertBalanced($totalDebit, $totalCredit);
            $this->assertPeriodOpen($company->id, $entryDate);
        }

        return DB::transaction(function () use (
            $company,
            $journal,
            $entryDate,
            $reference,
            $sourceType,
            $sourceId,
            $actor,
            $postImmediately,
            $reversedEntryId,
            $normalizedLines,
            $totalDebit,
            $totalCredit,
        ) {
            $seq = JournalEntry::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;
            $entryNumber = sprintf('%s-%s-%05d', $journal->code, date('Y', strtotime($entryDate)), $seq);

            $entry = JournalEntry::query()->create([
                'tenant_id' => $company->tenant_id,
                'company_id' => $company->id,
                'journal_id' => $journal->id,
                'entry_number' => $entryNumber,
                'entry_date' => $entryDate,
                'reference' => $reference,
                'status' => $postImmediately ? 'posted' : 'draft',
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'reversed_entry_id' => $reversedEntryId,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'posted_by' => $postImmediately ? $actor?->id : null,
                'posted_at' => $postImmediately ? now() : null,
            ]);

            foreach ($normalizedLines as $nl) {
                JournalEntryLine::query()->create([
                    'journal_entry_id' => $entry->id,
                    ...$nl,
                ]);
            }

            if ($postImmediately) {
                $this->audit->record(
                    event: 'accounting.journal.posted',
                    auditableType: 'journal_entry',
                    auditableId: $entry->id,
                    newValues: [
                        'entry_number' => $entry->entry_number,
                        'total_debit' => $totalDebit,
                        'total_credit' => $totalCredit,
                    ],
                    tenantId: $company->tenant_id,
                    companyId: $company->id,
                    actor: $actor,
                );
            }

            return $entry->load('lines.account');
        });
    }

    public function postDraftEntry(JournalEntry $entry, ?User $actor = null): JournalEntry
    {
        if ($entry->status !== 'draft') {
            throw new DomainException('Only draft journal entries can be posted.', 'INVALID_ENTRY_STATE', 422);
        }

        $entry->load('lines');
        $totalDebit = '0.000000';
        $totalCredit = '0.000000';
        foreach ($entry->lines as $line) {
            $totalDebit = Decimal::add($totalDebit, $line->debit);
            $totalCredit = Decimal::add($totalCredit, $line->credit);
        }

        $this->assertBalanced($totalDebit, $totalCredit);
        $this->assertPeriodOpen($entry->company_id, $entry->entry_date->format('Y-m-d'));

        $entry->update([
            'status' => 'posted',
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'posted_by' => $actor?->id,
            'posted_at' => now(),
        ]);

        $this->audit->record(
            event: 'accounting.journal.posted',
            auditableType: 'journal_entry',
            auditableId: $entry->id,
            newValues: ['entry_number' => $entry->entry_number, 'total_debit' => $totalDebit],
            tenantId: $entry->tenant_id,
            companyId: $entry->company_id,
            actor: $actor,
        );

        return $entry->fresh()->load('lines.account');
    }

    public function reverseEntry(JournalEntry $original, Company $company, string $reversalDate, ?User $actor = null): JournalEntry
    {
        if ($original->status !== 'posted') {
            throw new DomainException('Only posted journal entries can be reversed.', 'INVALID_REVERSAL_STATE', 422);
        }

        $original->load('lines', 'journal');
        $mirrorLines = [];
        foreach ($original->lines as $line) {
            $mirrorLines[] = [
                'account_id' => $line->account_id,
                'contact_id' => $line->contact_id,
                'description' => "Reversal of {$original->entry_number}: {$line->description}",
                'debit' => $line->credit,
                'credit' => $line->debit,
                'cost_center' => $line->cost_center,
            ];
        }

        return DB::transaction(function () use ($original, $company, $reversalDate, $mirrorLines, $actor) {
            $reversal = $this->createAndPostEntry(
                company: $company,
                journal: $original->journal,
                entryDate: $reversalDate,
                lines: $mirrorLines,
                reference: "REV-{$original->entry_number}",
                sourceType: 'reversal',
                sourceId: $original->id,
                actor: $actor,
                postImmediately: true,
                reversedEntryId: $original->id,
            );

            $original->update(['status' => 'reversed']);

            $this->audit->record(
                event: 'accounting.journal.reversed',
                auditableType: 'journal_entry',
                auditableId: $original->id,
                newValues: ['reversal_entry_id' => $reversal->id, 'reversal_number' => $reversal->entry_number],
                tenantId: $company->tenant_id,
                companyId: $company->id,
                actor: $actor,
            );

            return $reversal;
        });
    }

    public function postInvoiceJournal(Invoice $invoice, Company $company, ?User $actor = null): JournalEntry
    {
        $this->ensureDefaultCoa($company);

        $isCustomerSide = in_array($invoice->invoice_type, ['customer_invoice', 'customer_credit_note'], true);
        $isCreditOrDebitNote = in_array($invoice->invoice_type, ['customer_credit_note', 'supplier_debit_note'], true);

        $journalCode = $isCustomerSide ? 'SAL' : 'PUR';
        $journal = Journal::query()->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('code', $journalCode)
            ->firstOrFail();

        $arAccount = $this->accountBySubType($company->id, 'receivable');
        $apAccount = $this->accountBySubType($company->id, 'payable');
        $revAccount = $this->accountBySubType($company->id, 'revenue');
        $expAccount = $this->accountBySubType($company->id, 'expense');
        $taxAccount = $this->accountBySubType($company->id, 'tax');

        $lines = [];
        if ($isCustomerSide) {
            // Normal Customer Invoice: Dr AR (grand_total), Cr Revenue (subtotal), Cr Tax Payable (tax_total)
            // Credit Note flips Dr/Cr
            $lines[] = [
                'account_id' => $arAccount->id,
                'contact_id' => $invoice->contact_id,
                'description' => "Receivable — {$invoice->invoice_number}",
                'debit' => $isCreditOrDebitNote ? '0' : $invoice->grand_total,
                'credit' => $isCreditOrDebitNote ? $invoice->grand_total : '0',
            ];
            $lines[] = [
                'account_id' => $revAccount->id,
                'contact_id' => $invoice->contact_id,
                'description' => "Revenue — {$invoice->invoice_number}",
                'debit' => $isCreditOrDebitNote ? $invoice->subtotal : '0',
                'credit' => $isCreditOrDebitNote ? '0' : $invoice->subtotal,
            ];
            if (Decimal::comp($invoice->tax_total, '0') > 0) {
                $lines[] = [
                    'account_id' => $taxAccount->id,
                    'contact_id' => $invoice->contact_id,
                    'description' => "Output Tax — {$invoice->invoice_number}",
                    'debit' => $isCreditOrDebitNote ? $invoice->tax_total : '0',
                    'credit' => $isCreditOrDebitNote ? '0' : $invoice->tax_total,
                ];
            }
        } else {
            // Supplier Bill: Dr Expense (subtotal), Dr Tax (tax_total), Cr AP (grand_total)
            $lines[] = [
                'account_id' => $expAccount->id,
                'contact_id' => $invoice->contact_id,
                'description' => "Expense — {$invoice->invoice_number}",
                'debit' => $isCreditOrDebitNote ? '0' : $invoice->subtotal,
                'credit' => $isCreditOrDebitNote ? $invoice->subtotal : '0',
            ];
            if (Decimal::comp($invoice->tax_total, '0') > 0) {
                $lines[] = [
                    'account_id' => $taxAccount->id,
                    'contact_id' => $invoice->contact_id,
                    'description' => "Input Tax — {$invoice->invoice_number}",
                    'debit' => $isCreditOrDebitNote ? '0' : $invoice->tax_total,
                    'credit' => $isCreditOrDebitNote ? $invoice->tax_total : '0',
                ];
            }
            $lines[] = [
                'account_id' => $apAccount->id,
                'contact_id' => $invoice->contact_id,
                'description' => "Payable — {$invoice->invoice_number}",
                'debit' => $isCreditOrDebitNote ? $invoice->grand_total : '0',
                'credit' => $isCreditOrDebitNote ? '0' : $invoice->grand_total,
            ];
        }

        return $this->createAndPostEntry(
            company: $company,
            journal: $journal,
            entryDate: $invoice->issue_date->format('Y-m-d'),
            lines: $lines,
            reference: $invoice->invoice_number,
            sourceType: 'invoice',
            sourceId: $invoice->id,
            actor: $actor,
            postImmediately: true,
        );
    }

    public function registerPayment(
        Company $company,
        Invoice $invoice,
        string $amount,
        string $paymentDate,
        string $method = 'bank_transfer',
        ?string $reference = null,
        ?User $actor = null,
    ): Payment {
        if (! in_array($invoice->status, ['posted', 'partial'], true)) {
            throw new DomainException('Payments can only be registered against posted or partial invoices.', 'INVOICE_NOT_PAYABLE', 422);
        }

        $payAmt = Decimal::normalize($amount);
        if (Decimal::comp($payAmt, '0') <= 0) {
            throw new DomainException('Payment amount must be greater than zero.', 'INVALID_PAYMENT_AMOUNT', 422);
        }
        if (Decimal::comp($payAmt, $invoice->amount_due) > 0) {
            throw new DomainException("Payment ({$payAmt}) exceeds invoice amount due ({$invoice->amount_due}).", 'OVERPAYMENT', 422);
        }

        $this->ensureDefaultCoa($company);
        $journalCode = $method === 'cash' ? 'CSH' : 'BNK';
        $journal = Journal::query()->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('code', $journalCode)
            ->firstOrFail();

        $liquidityAccountId = $journal->default_account_id;
        $isInbound = in_array($invoice->invoice_type, ['customer_invoice', 'supplier_debit_note'], true);
        $counterpartAccount = $this->accountBySubType(
            $company->id,
            in_array($invoice->invoice_type, ['customer_invoice', 'customer_credit_note'], true) ? 'receivable' : 'payable',
        );

        return DB::transaction(function () use (
            $company,
            $invoice,
            $journal,
            $liquidityAccountId,
            $counterpartAccount,
            $isInbound,
            $payAmt,
            $paymentDate,
            $method,
            $reference,
            $actor,
        ) {
            $seq = Payment::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;
            $payNumber = sprintf('PAY-%s-%05d', date('Y', strtotime($paymentDate)), $seq);

            $lines = [
                [
                    'account_id' => $liquidityAccountId,
                    'contact_id' => $invoice->contact_id,
                    'description' => "Payment {$payNumber} ({$invoice->invoice_number})",
                    'debit' => $isInbound ? $payAmt : '0',
                    'credit' => $isInbound ? '0' : $payAmt,
                ],
                [
                    'account_id' => $counterpartAccount->id,
                    'contact_id' => $invoice->contact_id,
                    'description' => "Settlement {$invoice->invoice_number}",
                    'debit' => $isInbound ? '0' : $payAmt,
                    'credit' => $isInbound ? $payAmt : '0',
                ],
            ];

            $je = $this->createAndPostEntry(
                company: $company,
                journal: $journal,
                entryDate: $paymentDate,
                lines: $lines,
                reference: $reference ?? $payNumber,
                sourceType: 'payment',
                sourceId: $invoice->id,
                actor: $actor,
                postImmediately: true,
            );

            $payment = Payment::query()->create([
                'tenant_id' => $company->tenant_id,
                'company_id' => $company->id,
                'payment_number' => $payNumber,
                'direction' => $isInbound ? 'inbound' : 'outbound',
                'contact_id' => $invoice->contact_id,
                'invoice_id' => $invoice->id,
                'journal_id' => $journal->id,
                'journal_entry_id' => $je->id,
                'payment_date' => $paymentDate,
                'currency_code' => $invoice->currency_code,
                'amount' => $payAmt,
                'method' => $method,
                'reference' => $reference,
                'status' => 'posted',
                'created_by' => $actor?->id,
            ]);

            $newPaid = Decimal::add($invoice->amount_paid, $payAmt);
            $newDue = Decimal::sub($invoice->grand_total, $newPaid);
            $newStatus = Decimal::comp($newDue, '0') === 0 ? 'paid' : 'partial';

            $invoice->update([
                'amount_paid' => $newPaid,
                'amount_due' => $newDue,
                'status' => $newStatus,
            ]);

            return $payment;
        });
    }

    public function reconcileBankLine(BankStatementLine $line, Payment $payment, ?User $actor = null): BankStatementLine
    {
        if ($line->is_reconciled) {
            throw new DomainException('Bank statement line is already reconciled.', 'ALREADY_RECONCILED', 422);
        }

        $expectedSignedAmount = $payment->direction === 'inbound'
            ? $payment->amount
            : Decimal::mul($payment->amount, '-1');

        if (Decimal::comp($line->amount, $expectedSignedAmount) !== 0) {
            throw new DomainException(
                "Statement amount ({$line->amount}) does not match payment ({$expectedSignedAmount}).",
                'RECONCILIATION_MISMATCH',
                422,
            );
        }

        return DB::transaction(function () use ($line, $payment, $actor) {
            $line->update([
                'is_reconciled' => true,
                'matched_payment_id' => $payment->id,
            ]);

            if ($payment->journal_entry_id) {
                JournalEntryLine::query()
                    ->where('journal_entry_id', $payment->journal_entry_id)
                    ->update(['reconciled' => true]);
            }

            $this->audit->record(
                event: 'accounting.bank.reconciled',
                auditableType: 'bank_statement_line',
                auditableId: $line->id,
                newValues: ['payment_id' => $payment->id, 'amount' => $line->amount],
                tenantId: $line->tenant_id,
                companyId: $line->company_id,
                actor: $actor,
            );

            return $line->fresh();
        });
    }

    public function depreciateAsset(FixedAsset $asset, Company $company, string $entryDate, ?User $actor = null): JournalEntry
    {
        if ($asset->status === 'disposed') {
            throw new DomainException('Disposed assets cannot be depreciated.', 'ASSET_DISPOSED', 422);
        }

        $this->ensureDefaultCoa($company);

        $depreciableBase = Decimal::sub($asset->acquisition_cost, $asset->salvage_value);
        $remaining = Decimal::sub($depreciableBase, $asset->accumulated_depreciation);
        if (Decimal::comp($remaining, '0') <= 0) {
            throw new DomainException('Asset is already fully depreciated.', 'FULLY_DEPRECIATED', 422);
        }

        $monthly = Decimal::round(Decimal::div($depreciableBase, (string) $asset->useful_life_months), 2);
        $monthlyNorm = Decimal::normalize($monthly);
        $charge = Decimal::comp($monthlyNorm, $remaining) > 0 ? $remaining : $monthlyNorm;

        $journal = Journal::query()->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('code', 'GEN')
            ->firstOrFail();

        $depExp = $this->accountBySubType($company->id, 'depreciation');
        $accumDep = $this->accountBySubType($company->id, 'accum_depreciation');

        return DB::transaction(function () use ($asset, $company, $journal, $entryDate, $depExp, $accumDep, $charge, $actor) {
            $je = $this->createAndPostEntry(
                company: $company,
                journal: $journal,
                entryDate: $entryDate,
                lines: [
                    [
                        'account_id' => $depExp->id,
                        'description' => "Monthly depreciation: {$asset->name}",
                        'debit' => $charge,
                        'credit' => '0',
                    ],
                    [
                        'account_id' => $accumDep->id,
                        'description' => "Accumulated depreciation: {$asset->name}",
                        'debit' => '0',
                        'credit' => $charge,
                    ],
                ],
                reference: "DEP-{$asset->asset_code}",
                sourceType: 'fixed_asset',
                sourceId: $asset->id,
                actor: $actor,
            );

            $asset->update([
                'accumulated_depreciation' => Decimal::add($asset->accumulated_depreciation, $charge),
            ]);

            return $je;
        });
    }

    /**
     * Depreciate all active non-disposed fixed assets for a company, skipping assets already depreciated in the target month.
     *
     * @return array{depreciated_count: int, skipped_count: int, entries: array<int, JournalEntry>}
     */
    public function depreciateAllActiveAssets(Company $company, string $entryDate, ?User $actor = null): array
    {
        $this->ensureDefaultCoa($company);
        $target = Carbon::parse($entryDate);
        $monthStart = $target->copy()->startOfMonth()->toDateString();
        $monthEnd = $target->copy()->endOfMonth()->toDateString();

        $assets = FixedAsset::query()
            ->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('status', '!=', 'disposed')
            ->orderBy('asset_code')
            ->get();

        $entries = [];
        $skipped = 0;

        foreach ($assets as $asset) {
            $depreciableBase = Decimal::sub($asset->acquisition_cost, $asset->salvage_value);
            $remaining = Decimal::sub($depreciableBase, $asset->accumulated_depreciation);
            if (Decimal::comp($remaining, '0') <= 0) {
                $skipped++;

                continue;
            }

            $alreadyPostedThisMonth = JournalEntry::query()
                ->withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('source_type', 'fixed_asset')
                ->where('source_id', $asset->id)
                ->where('status', 'posted')
                ->whereDate('entry_date', '>=', $monthStart)
                ->whereDate('entry_date', '<=', $monthEnd)
                ->exists();

            if ($alreadyPostedThisMonth) {
                $skipped++;

                continue;
            }

            $entries[] = $this->depreciateAsset($asset, $company, $entryDate, $actor);
        }

        if (count($entries) > 0) {
            $this->audit->record(
                event: 'accounting.assets.batch_depreciated',
                auditableType: 'fixed_asset_batch',
                auditableId: $company->id,
                newValues: [
                    'entry_date' => $entryDate,
                    'depreciated_count' => count($entries),
                    'skipped_count' => $skipped,
                ],
                tenantId: $company->tenant_id,
                companyId: $company->id,
                actor: $actor,
            );
        }

        return [
            'depreciated_count' => count($entries),
            'skipped_count' => $skipped,
            'entries' => $entries,
        ];
    }

    public function trialBalance(string $companyId, ?string $asOfDate = null): array
    {
        $accounts = Account::query()
            ->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->orderBy('code')
            ->get();

        $lines = JournalEntryLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
            ->where('journal_entries.company_id', $companyId)
            ->where('journal_entries.status', 'posted')
            ->when($asOfDate, fn ($q) => $q->whereDate('journal_entries.entry_date', '<=', $asOfDate))
            ->select('journal_entry_lines.account_id', 'journal_entry_lines.debit', 'journal_entry_lines.credit')
            ->get()
            ->groupBy('account_id');

        $rows = [];
        $grandDebit = '0.000000';
        $grandCredit = '0.000000';

        foreach ($accounts as $acc) {
            $accLines = $lines->get($acc->id, collect());
            $debit = '0.000000';
            $credit = '0.000000';
            foreach ($accLines as $l) {
                $debit = Decimal::add($debit, $l->debit);
                $credit = Decimal::add($credit, $l->credit);
            }
            if (Decimal::comp($debit, '0') === 0 && Decimal::comp($credit, '0') === 0) {
                continue;
            }
            $grandDebit = Decimal::add($grandDebit, $debit);
            $grandCredit = Decimal::add($grandCredit, $credit);
            $rows[] = [
                'account_id' => $acc->id,
                'code' => $acc->code,
                'name' => $acc->name,
                'type' => $acc->type,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => Decimal::sub($debit, $credit),
            ];
        }

        return [
            'rows' => $rows,
            'total_debit' => $grandDebit,
            'total_credit' => $grandCredit,
            'is_balanced' => Decimal::comp($grandDebit, $grandCredit) === 0,
        ];
    }

    public function financialStatements(string $companyId): array
    {
        $tb = $this->trialBalance($companyId);
        $revenue = '0.000000';
        $expenses = '0.000000';
        $assets = '0.000000';
        $liabilities = '0.000000';
        $equity = '0.000000';

        $plRows = [];
        $bsRows = [];

        foreach ($tb['rows'] as $row) {
            if ($row['type'] === 'revenue') {
                $net = Decimal::sub($row['credit'], $row['debit']);
                $revenue = Decimal::add($revenue, $net);
                $plRows[] = [...$row, 'net' => $net];
            } elseif ($row['type'] === 'expense') {
                $net = Decimal::sub($row['debit'], $row['credit']);
                $expenses = Decimal::add($expenses, $net);
                $plRows[] = [...$row, 'net' => $net];
            } elseif ($row['type'] === 'asset') {
                $net = Decimal::sub($row['debit'], $row['credit']);
                $assets = Decimal::add($assets, $net);
                $bsRows[] = [...$row, 'net' => $net];
            } elseif ($row['type'] === 'liability') {
                $net = Decimal::sub($row['credit'], $row['debit']);
                $liabilities = Decimal::add($liabilities, $net);
                $bsRows[] = [...$row, 'net' => $net];
            } elseif ($row['type'] === 'equity') {
                $net = Decimal::sub($row['credit'], $row['debit']);
                $equity = Decimal::add($equity, $net);
                $bsRows[] = [...$row, 'net' => $net];
            }
        }

        $netProfit = Decimal::sub($revenue, $expenses);
        $totalEquityWithProfit = Decimal::add($equity, $netProfit);
        $liabilitiesAndEquity = Decimal::add($liabilities, $totalEquityWithProfit);

        // Cash Flow summary across liquidity accounts (bank + cash)
        $liquidityIds = Account::query()
            ->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->whereIn('sub_type', ['bank', 'cash'])
            ->pluck('id')
            ->all();

        $cashIn = '0.000000';
        $cashOut = '0.000000';
        if ($liquidityIds !== []) {
            $cashLines = JournalEntryLine::query()
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
                ->where('journal_entries.company_id', $companyId)
                ->where('journal_entries.status', 'posted')
                ->whereIn('journal_entry_lines.account_id', $liquidityIds)
                ->get(['journal_entry_lines.debit', 'journal_entry_lines.credit']);

            foreach ($cashLines as $cl) {
                $cashIn = Decimal::add($cashIn, (string) $cl->debit);
                $cashOut = Decimal::add($cashOut, (string) $cl->credit);
            }
        }
        $netCashFlow = Decimal::sub($cashIn, $cashOut);

        return [
            'profit_and_loss' => [
                'revenue' => $revenue,
                'expenses' => $expenses,
                'net_profit' => $netProfit,
                'rows' => $plRows,
            ],
            'balance_sheet' => [
                'assets' => $assets,
                'liabilities' => $liabilities,
                'equity' => $equity,
                'current_earnings' => $netProfit,
                'liabilities_and_equity' => $liabilitiesAndEquity,
                'is_balanced' => Decimal::comp($assets, $liabilitiesAndEquity) === 0,
                'rows' => $bsRows,
            ],
            'cash_flow' => [
                'cash_inflows' => $cashIn,
                'cash_outflows' => $cashOut,
                'net_cash_flow' => $netCashFlow,
            ],
            'trial_balance' => $tb,
        ];
    }

    public function convertCurrency(string $companyId, string $amount, string $fromCurrency, string $toCurrency): string
    {
        $from = strtoupper($fromCurrency);
        $to = strtoupper($toCurrency);
        if ($from === $to) {
            return Decimal::normalize($amount);
        }

        $rate = CurrencyRate::query()
            ->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('from_currency', $from)
            ->where('to_currency', $to)
            ->orderByDesc('effective_date')
            ->first();

        if (! $rate) {
            throw new DomainException("No exchange rate configured for {$from} -> {$to}.", 'MISSING_EXCHANGE_RATE', 422);
        }

        return Decimal::normalize(Decimal::round(Decimal::mul($amount, (string) $rate->rate), 2));
    }

    /**
     * Compute AR/AP aging buckets (current, 1-30, 31-60, 61-90, 90+ days overdue) using BCmath.
     *
     * @return array{buckets: array<string, string>, total_due: string, rows: list<array<string, mixed>>}
     */
    public function agingSummary(string $companyId, string $invoiceType = 'customer_invoice'): array
    {
        $buckets = [
            'current' => '0.000000',
            'days_1_30' => '0.000000',
            'days_31_60' => '0.000000',
            'days_61_90' => '0.000000',
            'days_90_plus' => '0.000000',
        ];
        $totalDue = '0.000000';
        $today = Carbon::today();
        $rows = [];

        $open = Invoice::query()
            ->withoutGlobalScopes()
            ->with('contact:id,name')
            ->where('company_id', $companyId)
            ->where('invoice_type', $invoiceType)
            ->whereIn('status', ['posted', 'partial'])
            ->get();

        foreach ($open as $inv) {
            $due = Decimal::normalize((string) $inv->amount_due);
            if (Decimal::comp($due, '0') <= 0) {
                continue;
            }

            $dueDate = $inv->due_date ? Carbon::parse($inv->due_date->toDateString()) : $today;
            $daysOverdue = (int) max(0, $dueDate->diffInDays($today, false));

            $bucketKey = match (true) {
                $daysOverdue === 0 => 'current',
                $daysOverdue <= 30 => 'days_1_30',
                $daysOverdue <= 60 => 'days_31_60',
                $daysOverdue <= 90 => 'days_61_90',
                default => 'days_90_plus',
            };

            $buckets[$bucketKey] = Decimal::add($buckets[$bucketKey], $due);
            $totalDue = Decimal::add($totalDue, $due);

            $rows[] = [
                'invoice_number' => $inv->invoice_number,
                'contact' => $inv->contact?->name ?? '—',
                'due_date' => $dueDate->toDateString(),
                'days_overdue' => $daysOverdue,
                'bucket' => $bucketKey,
                'amount_due' => Decimal::round($due, 2),
            ];
        }

        return [
            'buckets' => array_map(fn (string $v) => Decimal::round($v, 2), $buckets),
            'total_due' => Decimal::round($totalDue, 2),
            'rows' => $rows,
        ];
    }

    /**
     * Bulk import bank statement rows into a journal and optionally run deterministic auto-matching.
     *
     * @param  array<int, array{transaction_date: string, description: string, reference?: ?string, amount: string|float|int}>  $rows
     * @return array{imported_count: int, matched_count: int, unmatched_count: int, lines: array<int, BankStatementLine>}
     */
    public function importBankStatements(
        Company $company,
        Journal $journal,
        array $rows,
        bool $autoMatch = true,
        ?User $actor = null,
    ): array {
        $imported = DB::transaction(function () use ($company, $journal, $rows) {
            $created = [];
            foreach ($rows as $row) {
                $amount = Decimal::normalize((string) $row['amount']);
                if (Decimal::comp($amount, '0') === 0) {
                    continue;
                }
                $created[] = BankStatementLine::query()->create([
                    'tenant_id' => $company->tenant_id,
                    'company_id' => $company->id,
                    'journal_id' => $journal->id,
                    'transaction_date' => $row['transaction_date'],
                    'description' => trim((string) $row['description']),
                    'reference' => isset($row['reference']) && trim((string) $row['reference']) !== '' ? trim((string) $row['reference']) : null,
                    'amount' => $amount,
                    'is_reconciled' => false,
                ]);
            }

            return $created;
        });

        $matchedCount = 0;
        if ($autoMatch && count($imported) > 0) {
            $matchSummary = $this->autoMatchBankStatements($company->id, $actor);
            $matchedCount = $matchSummary['matched_count'];
        }

        $this->audit->record(
            event: 'accounting.bank.imported',
            auditableType: 'journal',
            auditableId: $journal->id,
            newValues: ['imported_count' => count($imported), 'matched_count' => $matchedCount],
            tenantId: $company->tenant_id,
            companyId: $company->id,
            actor: $actor,
        );

        $freshLines = array_map(fn (BankStatementLine $l) => $l->fresh('matchedPayment:id,payment_number'), $imported);
        $unmatchedCount = count(array_filter($freshLines, fn (?BankStatementLine $l) => $l && ! $l->is_reconciled));

        return [
            'imported_count' => count($freshLines),
            'matched_count' => $matchedCount,
            'unmatched_count' => $unmatchedCount,
            'lines' => $freshLines,
        ];
    }

    /**
     * Match unreconciled bank statement lines against unmatched payments by signed amount & reference.
     *
     * @return array{matched_count: int, remaining_unreconciled_count: int, matched_line_ids: array<int, string>}
     */
    public function autoMatchBankStatements(string $companyId, ?User $actor = null): array
    {
        $unreconciledLines = BankStatementLine::query()
            ->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('is_reconciled', false)
            ->orderBy('transaction_date')
            ->get();

        $alreadyMatchedPaymentIds = BankStatementLine::query()
            ->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('is_reconciled', true)
            ->whereNotNull('matched_payment_id')
            ->pluck('matched_payment_id')
            ->all();

        $availablePayments = Payment::query()
            ->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('status', 'posted')
            ->whereNotIn('id', $alreadyMatchedPaymentIds)
            ->orderBy('payment_date')
            ->get()
            ->keyBy('id');

        $matchedLineIds = [];

        foreach ($unreconciledLines as $line) {
            $candidates = $availablePayments->filter(function (Payment $payment) use ($line) {
                $expected = $payment->direction === 'inbound'
                    ? $payment->amount
                    : Decimal::mul($payment->amount, '-1');

                return Decimal::comp($line->amount, $expected) === 0;
            });

            if ($candidates->isEmpty()) {
                continue;
            }

            $haystack = strtolower(trim(($line->reference ?? '').' '.$line->description));
            $refMatches = $candidates->filter(function (Payment $payment) use ($haystack) {
                $payRef = strtolower(trim((string) ($payment->reference ?? '')));
                $payNum = strtolower(trim($payment->payment_number));

                return ($payRef !== '' && str_contains($haystack, $payRef))
                    || ($payNum !== '' && str_contains($haystack, $payNum));
            });

            $chosen = null;
            if ($refMatches->count() === 1) {
                $chosen = $refMatches->first();
            } elseif ($candidates->count() === 1) {
                $chosen = $candidates->first();
            }

            if ($chosen) {
                $this->reconcileBankLine($line, $chosen, $actor);
                $availablePayments->forget($chosen->id);
                $matchedLineIds[] = $line->id;
            }
        }

        $remaining = BankStatementLine::query()
            ->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('is_reconciled', false)
            ->count();

        return [
            'matched_count' => count($matchedLineIds),
            'remaining_unreconciled_count' => $remaining,
            'matched_line_ids' => $matchedLineIds,
        ];
    }

    /**
     * Dispose of a fixed asset, clearing cost and accumulated depreciation while posting gain/loss to GL.
     */
    public function disposeFixedAsset(FixedAsset $asset, Company $company, string $disposalAmount, ?User $actor = null): FixedAsset
    {
        if ($asset->status === 'disposed') {
            throw new DomainException('Fixed asset has already been disposed.', 'ASSET_ALREADY_DISPOSED', 422);
        }

        $proceeds = Decimal::normalize($disposalAmount);
        $this->ensureDefaultCoa($company);

        $assetAcc = Account::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', '1500')->firstOrFail();
        $accumAcc = Account::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', '1510')->firstOrFail();
        $bankAcc = $this->accountBySubType($company->id, 'bank');
        $gainAcc = Account::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', '4000')->firstOrFail();
        $lossAcc = Account::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', '6000')->firstOrFail();
        $journal = Journal::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'GEN')->firstOrFail();

        $acq = (string) $asset->acquisition_cost;
        $accum = (string) $asset->accumulated_depreciation;
        $nbv = Decimal::sub($acq, $accum);
        $diff = Decimal::sub($proceeds, $nbv);

        $lines = [
            ['account_id' => $assetAcc->id, 'description' => "Clear Asset {$asset->asset_code}", 'debit' => '0', 'credit' => $acq],
        ];
        if (Decimal::comp($accum, '0') > 0) {
            $lines[] = ['account_id' => $accumAcc->id, 'description' => "Clear Accum Depr {$asset->asset_code}", 'debit' => $accum, 'credit' => '0'];
        }
        if (Decimal::comp($proceeds, '0') > 0) {
            $lines[] = ['account_id' => $bankAcc->id, 'description' => "Disposal Proceeds {$asset->asset_code}", 'debit' => $proceeds, 'credit' => '0'];
        }
        if (Decimal::comp($diff, '0') > 0) {
            $lines[] = ['account_id' => $gainAcc->id, 'description' => "Gain on Disposal {$asset->asset_code}", 'debit' => '0', 'credit' => $diff];
        } elseif (Decimal::comp($diff, '0') < 0) {
            $lines[] = ['account_id' => $lossAcc->id, 'description' => "Loss on Disposal {$asset->asset_code}", 'debit' => ltrim($diff, '-'), 'credit' => '0'];
        }

        return DB::transaction(function () use ($asset, $company, $journal, $lines, $proceeds, $actor) {
            $this->createAndPostEntry(
                company: $company,
                journal: $journal,
                entryDate: now()->toDateString(),
                lines: $lines,
                reference: "DISP-{$asset->asset_code}",
                sourceType: 'fixed_asset_disposal',
                sourceId: $asset->id,
                actor: $actor,
            );

            $asset->update([
                'status' => 'disposed',
                'disposed_at' => now()->toDateString(),
                'disposal_amount' => $proceeds,
            ]);

            return $asset->fresh();
        });
    }

    /**
     * Execute a recurring journal template and advance its next run date cleanly.
     */
    public function runRecurringJournal(RecurringJournal $template, Company $company, ?User $actor = null): JournalEntry
    {
        if (! $template->is_active) {
            throw new DomainException('Recurring journal schedule is paused.', 'RECURRING_JOURNAL_PAUSED', 422);
        }

        $journal = Journal::query()->withoutGlobalScopes()->findOrFail($template->journal_id);

        return DB::transaction(function () use ($template, $company, $journal, $actor) {
            $entry = $this->createAndPostEntry(
                company: $company,
                journal: $journal,
                entryDate: $template->next_run_date->toDateString(),
                lines: $template->lines,
                reference: "REC-{$template->name}",
                sourceType: 'recurring_journal',
                sourceId: $template->id,
                actor: $actor,
            );

            $nextDate = match ($template->frequency) {
                'quarterly' => $template->next_run_date->copy()->addMonths(3),
                'annual' => $template->next_run_date->copy()->addYear(),
                default => $template->next_run_date->copy()->addMonth(),
            };

            $template->update([
                'next_run_date' => $nextDate->toDateString(),
                'last_run_at' => now(),
            ]);

            return $entry;
        });
    }

    private function assertBalanced(string $debit, string $credit): void
    {
        if (Decimal::comp($debit, '0') <= 0) {
            throw new DomainException('Journal entry total must be greater than zero.', 'ZERO_JOURNAL_TOTAL', 422);
        }
        if (Decimal::comp($debit, $credit) !== 0) {
            throw new DomainException(
                "Unbalanced journal entry: total debit ({$debit}) does not equal total credit ({$credit}).",
                'UNBALANCED_JOURNAL_ENTRY',
                422,
            );
        }
    }

    private function assertPeriodOpen(string $companyId, string $entryDate): void
    {
        $closed = FiscalPeriod::query()
            ->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('status', 'closed')
            ->whereDate('start_date', '<=', $entryDate)
            ->whereDate('end_date', '>=', $entryDate)
            ->exists();

        if ($closed) {
            throw new DomainException(
                "Fiscal period covering {$entryDate} is closed and locked against postings.",
                'FISCAL_PERIOD_LOCKED',
                422,
            );
        }
    }

    private function accountBySubType(string $companyId, string $subType): Account
    {
        return Account::query()
            ->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('sub_type', $subType)
            ->firstOrFail();
    }
}

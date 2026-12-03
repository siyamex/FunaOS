<?php

namespace App\Modules\Invoicing\Services;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Notifications\Services\NotificationService;
use App\Core\Shared\Decimal;
use App\Core\Shared\DomainEventDispatcher;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\Models\Company;
use App\Models\User;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Invoicing\Models\InvoiceLine;
use Illuminate\Support\Facades\DB;

/**
 * Shared invoice creation, posting, credit/debit reversal, and AR dunning workflows.
 */
final class InvoiceService
{
    public function __construct(
        private readonly AccountingService $accounting,
        private readonly AuditLogService $audit,
        private readonly DomainEventDispatcher $events,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Create a draft (or immediately posted) invoice/bill/credit/debit note using BCmath totals.
     *
     * @param  array<int, array{description: string, quantity: string|float|int, unit_price: string|float|int, tax_rate_percent?: string|float|int|null}>  $lines
     */
    public function createInvoice(
        Company $company,
        Contact $contact,
        string $invoiceType,
        array $lines,
        ?string $issueDate = null,
        ?string $dueDate = null,
        ?string $notes = null,
        ?User $actor = null,
        bool $postImmediately = false,
        ?string $salesOrderId = null,
        ?string $purchaseOrderId = null,
    ): Invoice {
        $invoice = DB::transaction(function () use ($company, $contact, $invoiceType, $lines, $issueDate, $dueDate, $notes, $salesOrderId, $purchaseOrderId) {
            $seq = Invoice::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;
            $prefix = str_starts_with($invoiceType, 'customer') ? 'INV' : 'BILL';
            $number = sprintf('%s-%s-%05d', $prefix, now()->format('Y'), $seq);

            $subtotal = '0.000000';
            $taxTotal = '0.000000';
            $computed = [];

            foreach ($lines as $l) {
                $qty = Decimal::normalize((string) $l['quantity']);
                $price = Decimal::normalize((string) $l['unit_price']);
                $taxPct = Decimal::normalize((string) ($l['tax_rate_percent'] ?? '0'));

                $lineSub = Decimal::round(Decimal::mul($qty, $price), 2);
                $lineTax = Decimal::round(Decimal::div(Decimal::mul($lineSub, $taxPct), '100'), 2);
                $lineTotal = Decimal::add($lineSub, $lineTax);

                $subtotal = Decimal::add($subtotal, $lineSub);
                $taxTotal = Decimal::add($taxTotal, $lineTax);

                $computed[] = [
                    'description' => $l['description'],
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'tax_rate_percent' => $taxPct,
                    'line_subtotal' => Decimal::normalize($lineSub),
                    'line_tax' => Decimal::normalize($lineTax),
                    'line_total' => $lineTotal,
                ];
            }

            $grand = Decimal::add($subtotal, $taxTotal);

            $inv = Invoice::query()->create([
                'tenant_id' => $company->tenant_id,
                'company_id' => $company->id,
                'invoice_number' => $number,
                'invoice_type' => $invoiceType,
                'contact_id' => $contact->id,
                'sales_order_id' => $salesOrderId,
                'purchase_order_id' => $purchaseOrderId,
                'status' => 'draft',
                'issue_date' => $issueDate ?? now()->toDateString(),
                'due_date' => $dueDate ?? now()->addDays(max(0, (int) ($contact->payment_terms_days ?: 30)))->toDateString(),
                'currency_code' => $company->currency_code,
                'subtotal' => $subtotal,
                'tax_total' => $taxTotal,
                'grand_total' => $grand,
                'amount_paid' => '0.000000',
                'amount_due' => $grand,
                'notes' => $notes,
            ]);

            foreach ($computed as $line) {
                InvoiceLine::query()->create([
                    'tenant_id' => $company->tenant_id,
                    'company_id' => $company->id,
                    'invoice_id' => $inv->id,
                    ...$line,
                ]);
            }

            return $inv;
        });

        $this->audit->record(
            event: 'invoicing.created',
            auditableType: 'invoice',
            auditableId: $invoice->id,
            newValues: ['invoice_number' => $invoice->invoice_number, 'invoice_type' => $invoiceType],
            tenantId: $company->tenant_id,
            companyId: $company->id,
            actor: $actor,
        );

        if ($postImmediately && $actor) {
            return $this->postInvoice($invoice, $company, $actor);
        }

        return $invoice->fresh()->load('contact', 'lines');
    }

    public function postInvoice(Invoice $invoice, Company $company, User $actor): Invoice
    {
        if ($invoice->status !== 'draft') {
            throw new DomainException('Only draft invoices can be posted.', 'INVOICE_ALREADY_POSTED', 422);
        }

        $je = DB::transaction(function () use ($invoice, $company, $actor) {
            $je = $this->accounting->postInvoiceJournal($invoice, $company, $actor);
            $invoice->update([
                'status' => 'posted',
                'journal_entry_id' => $je->id,
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ]);

            return $je;
        });

        $this->audit->record(
            event: 'invoicing.posted',
            auditableType: 'invoice',
            auditableId: $invoice->id,
            newValues: ['journal_entry' => $je->entry_number],
            tenantId: $company->tenant_id,
            companyId: $company->id,
            actor: $actor,
        );

        $this->events->dispatch('invoice.posted', [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'invoice_type' => $invoice->invoice_type,
            'grand_total' => (string) $invoice->grand_total,
            'status' => 'posted',
        ], $company, $actor);

        return $invoice->fresh()->load('contact', 'lines', 'journalEntry');
    }

    public function createReversalNote(
        Invoice $source,
        Company $company,
        User $actor,
        bool $postImmediately = true,
        ?string $notes = null,
    ): Invoice {
        if (! in_array($source->invoice_type, ['customer_invoice', 'supplier_bill'], true)) {
            throw new DomainException(
                'Credit/debit notes can only be generated from customer invoices or supplier bills.',
                'INVALID_CREDIT_NOTE_SOURCE',
                422,
            );
        }

        if (! in_array($source->status, ['posted', 'partial', 'paid'], true)) {
            throw new DomainException(
                'Post the document before issuing a credit or debit note.',
                'INVOICE_NOT_POSTED',
                422,
            );
        }

        $source->loadMissing(['contact', 'lines']);
        $targetType = $source->invoice_type === 'customer_invoice'
            ? 'customer_credit_note'
            : 'supplier_debit_note';

        $lines = $source->lines->map(fn (InvoiceLine $l) => [
            'description' => $l->description,
            'quantity' => $l->quantity,
            'unit_price' => $l->unit_price,
            'tax_rate_percent' => $l->tax_rate_percent,
        ])->all();

        $note = $this->createInvoice(
            company: $company,
            contact: $source->contact,
            invoiceType: $targetType,
            lines: $lines,
            issueDate: now()->toDateString(),
            dueDate: now()->toDateString(),
            notes: $notes ?: "Reversal note for {$source->invoice_number}",
            actor: $actor,
            postImmediately: $postImmediately,
        );

        // Reconcile source open AR/AP balance when the credit/debit note is immediately posted
        if ($postImmediately && Decimal::comp((string) $source->amount_due, '0') > 0) {
            $credited = Decimal::comp((string) $source->amount_due, (string) $note->grand_total) <= 0
                ? (string) $source->amount_due
                : (string) $note->grand_total;
            $remainingDue = Decimal::sub((string) $source->amount_due, $credited);
            $source->update([
                'amount_paid' => Decimal::add((string) $source->amount_paid, $credited),
                'amount_due' => $remainingDue,
                'status' => Decimal::comp($remainingDue, '0') === 0 ? 'paid' : 'partial',
            ]);
        }

        $this->audit->record(
            event: 'invoicing.credit_note.created',
            auditableType: 'invoice',
            auditableId: $note->id,
            newValues: [
                'source_invoice_id' => $source->id,
                'source_invoice_number' => $source->invoice_number,
                'note_type' => $targetType,
            ],
            tenantId: $company->tenant_id,
            companyId: $company->id,
            actor: $actor,
        );

        return $note;
    }

    /**
     * Send an overdue AR dunning notification and audit trail entry for an open customer invoice.
     *
     * @return array<string, mixed>
     */
    public function dispatchDunningReminder(
        Invoice $invoice,
        User $actor,
        ?string $note = null,
        ?Company $company = null,
    ): array {
        $invoice->loadMissing('contact:id,name,email');
        $daysOverdue = $invoice->due_date
            ? max(0, (int) $invoice->due_date->startOfDay()->diffInDays(now()->startOfDay(), false))
            : 0;
        $amountDue = Decimal::round((string) $invoice->amount_due, 2);
        $contactName = $invoice->contact?->name ?? 'Customer';
        $tenantId = $company?->tenant_id ?? $invoice->tenant_id;
        $companyId = $company?->id ?? $invoice->company_id;

        $this->notifications->send(
            recipient: $actor,
            title: "AR Dunning: {$invoice->invoice_number}",
            body: "Reminder issued to {$contactName} for {$invoice->currency_code} {$amountDue} ({$daysOverdue} days overdue).",
            type: 'invoicing_dunning',
            severity: $daysOverdue > 0 ? 'warning' : 'info',
            actionUrl: '/invoicing',
            companyId: $companyId,
            data: [
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'days_overdue' => $daysOverdue,
            ],
        );

        $this->audit->record(
            event: 'invoicing.dunning.sent',
            auditableType: 'invoice',
            auditableId: $invoice->id,
            newValues: [
                'invoice_number' => $invoice->invoice_number,
                'contact_name' => $contactName,
                'amount_due' => $amountDue,
                'days_overdue' => $daysOverdue,
                'note' => $note,
            ],
            tenantId: $tenantId,
            companyId: $companyId,
            actor: $actor,
        );

        return [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'contact_name' => $contactName,
            'due_date' => $invoice->due_date?->toDateString(),
            'amount_due' => $amountDue,
            'days_overdue' => $daysOverdue,
        ];
    }

    /**
     * Dispatch AR dunning reminders for all open overdue customer invoices in a company.
     *
     * @return array{reminded_count: int, total_overdue_amount: string, invoices: array<int, array<string, mixed>>}
     */
    public function runOverdueDunning(Company $company, User $actor): array
    {
        $today = now()->toDateString();

        $overdue = Invoice::query()
            ->withoutGlobalScopes()
            ->with('contact:id,name,email')
            ->where('company_id', $company->id)
            ->where('invoice_type', 'customer_invoice')
            ->whereIn('status', ['posted', 'partial'])
            ->whereDate('due_date', '<', $today)
            ->orderBy('due_date')
            ->get()
            ->filter(fn (Invoice $inv) => Decimal::comp((string) $inv->amount_due, '0') > 0);

        $items = [];
        $totalOverdue = '0.000000';

        foreach ($overdue as $invoice) {
            $items[] = $this->dispatchDunningReminder($invoice, $actor, null, $company);
            $totalOverdue = Decimal::add($totalOverdue, (string) $invoice->amount_due);
        }

        return [
            'reminded_count' => count($items),
            'total_overdue_amount' => Decimal::round($totalOverdue, 2),
            'invoices' => $items,
        ];
    }
}

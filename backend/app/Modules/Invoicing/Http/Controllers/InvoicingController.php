<?php

namespace App\Modules\Invoicing\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Notifications\Services\NotificationService;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Invoicing\Services\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoicingController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly AccountingService $accounting,
        private readonly InvoiceService $invoices,
        private readonly AuditLogService $audit,
        private readonly NotificationService $notifications,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->ensureEnabled();

        $query = Invoice::query()
            ->with(['contact:id,name,email', 'lines', 'journalEntry:id,entry_number,status'])
            ->orderByDesc('created_at');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($type = $request->query('invoice_type')) {
            $query->where('invoice_type', $type);
        }

        return response()->json([
            'data' => $query->get(),
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $this->ensureEnabled();

        $query = Invoice::query()
            ->with(['contact:id,name,email', 'journalEntry:id,entry_number'])
            ->orderByDesc('created_at');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($type = $request->query('invoice_type')) {
            $query->where('invoice_type', $type);
        }

        $rows = $query->get()->map(fn (Invoice $inv) => [
            $inv->invoice_number,
            $inv->invoice_type,
            $inv->contact?->name ?? '',
            $inv->status,
            $inv->issue_date?->toDateString() ?? '',
            $inv->due_date?->toDateString() ?? '',
            $inv->currency_code,
            Decimal::round((string) $inv->grand_total, 2),
            Decimal::round((string) $inv->amount_paid, 2),
            Decimal::round((string) $inv->amount_due, 2),
            $inv->journalEntry?->entry_number ?? '',
        ])->all();

        $this->audit->record('invoicing.invoices.exported', 'invoice', $this->context->company()->id, null, [
            'row_count' => count($rows),
            'status_filter' => $request->query('status'),
        ]);

        return CsvExport::streamDownload(
            'invoices-' . now()->format('Y-m-d') . '.csv',
            ['Invoice #', 'Type', 'Partner', 'Status', 'Issue Date', 'Due Date', 'Currency', 'Grand Total', 'Amount Paid', 'Amount Due', 'Journal Entry #'],
            $rows,
        );
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'invoice_type' => ['required', 'in:customer_invoice,customer_credit_note,supplier_bill,supplier_debit_note'],
            'contact_id' => ['required', 'uuid'],
            'issue_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0'],
            'lines.*.tax_rate_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $company = $this->context->company();
        $contact = Contact::query()->findOrFail($data['contact_id']);

        $invoice = $this->invoices->createInvoice(
            company: $company,
            contact: $contact,
            invoiceType: $data['invoice_type'],
            lines: $data['lines'],
            issueDate: $data['issue_date'] ?? null,
            dueDate: $data['due_date'] ?? null,
            notes: $data['notes'] ?? null,
            actor: $request->user(),
        );

        return response()->json(['data' => $invoice], 201);
    }

    public function post(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $invoice = Invoice::query()->findOrFail($id);

        return response()->json([
            'data' => $this->invoices->postInvoice($invoice, $this->context->company(), $request->user()),
        ]);
    }

    public function cancel(string $id): JsonResponse
    {
        $this->ensureEnabled();
        $invoice = Invoice::query()->findOrFail($id);

        if ($invoice->status !== 'draft') {
            throw new DomainException(
                'Only draft invoices or bills can be cancelled directly. Issue a credit or debit note for posted entries.',
                'INVALID_INVOICE_STATE',
                422,
            );
        }

        $invoice->update(['status' => 'cancelled']);

        $this->audit->record('invoicing.invoice.cancelled', 'invoice', $invoice->id, null, [
            'invoice_number' => $invoice->invoice_number,
        ]);

        return response()->json(['data' => $invoice->fresh()->load('contact:id,name,email', 'lines', 'journalEntry:id,entry_number,status')]);
    }

    public function createCreditNote(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $source = Invoice::query()->findOrFail($id);
        $data = $request->validate([
            'post_immediately' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $note = $this->invoices->createReversalNote(
            source: $source,
            company: $this->context->company(),
            actor: $request->user(),
            postImmediately: (bool) ($data['post_immediately'] ?? true),
            notes: $data['notes'] ?? null,
        );

        return response()->json(['data' => $note], 201);
    }

    public function registerPayment(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $invoice = Invoice::query()->findOrFail($id);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_date' => ['nullable', 'date'],
            'method' => ['nullable', 'in:bank_transfer,cash,card,gateway'],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);

        $payment = $this->accounting->registerPayment(
            company: $this->context->company(),
            invoice: $invoice,
            amount: (string) $data['amount'],
            paymentDate: $data['payment_date'] ?? now()->toDateString(),
            method: $data['method'] ?? 'bank_transfer',
            reference: $data['reference'] ?? null,
            actor: $request->user(),
        );

        return response()->json([
            'data' => [
                'payment' => $payment,
                'invoice' => $invoice->fresh()->load('contact', 'lines', 'journalEntry'),
            ],
        ], 201);
    }

    public function remind(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'force' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $invoice = Invoice::query()->with('contact:id,name,email')->findOrFail($id);
        if (
            $invoice->invoice_type !== 'customer_invoice'
            || ! in_array($invoice->status, ['posted', 'partial'], true)
            || Decimal::comp((string) $invoice->amount_due, '0') <= 0
        ) {
            throw new DomainException(
                'Only open posted or partially paid customer invoices can receive payment reminders.',
                'INVOICE_NOT_RECEIVABLE_OPEN',
                422,
            );
        }

        $isOverdue = $invoice->due_date && $invoice->due_date->toDateString() < now()->toDateString();
        if (! $isOverdue && ! ($data['force'] ?? false)) {
            throw new DomainException(
                'Invoice is not overdue yet. Pass force=true to send an early reminder.',
                'INVOICE_NOT_OVERDUE',
                422,
            );
        }

        $summary = $this->dispatchDunningReminder($invoice, $request->user(), $data['note'] ?? null);

        return response()->json(['data' => $summary]);
    }

    public function runDunning(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $today = now()->toDateString();

        $overdue = Invoice::query()
            ->with('contact:id,name,email')
            ->where('invoice_type', 'customer_invoice')
            ->whereIn('status', ['posted', 'partial'])
            ->whereDate('due_date', '<', $today)
            ->orderBy('due_date')
            ->get()
            ->filter(fn (Invoice $inv) => Decimal::comp((string) $inv->amount_due, '0') > 0);

        $items = [];
        $totalOverdue = '0.000000';

        foreach ($overdue as $invoice) {
            $items[] = $this->dispatchDunningReminder($invoice, $request->user());
            $totalOverdue = Decimal::add($totalOverdue, (string) $invoice->amount_due);
        }

        return response()->json([
            'data' => [
                'reminded_count' => count($items),
                'total_overdue_amount' => Decimal::round($totalOverdue, 2),
                'invoices' => $items,
            ],
        ]);
    }

    private function dispatchDunningReminder(Invoice $invoice, \App\Models\User $actor, ?string $note = null): array
    {
        $daysOverdue = $invoice->due_date
            ? max(0, (int) $invoice->due_date->startOfDay()->diffInDays(now()->startOfDay(), false))
            : 0;
        $amountDue = Decimal::round((string) $invoice->amount_due, 2);
        $contactName = $invoice->contact?->name ?? 'Customer';

        $this->notifications->send(
            recipient: $actor,
            title: "AR Dunning: {$invoice->invoice_number}",
            body: "Reminder issued to {$contactName} for {$invoice->currency_code} {$amountDue} ({$daysOverdue} days overdue).",
            type: 'invoicing_dunning',
            severity: $daysOverdue > 0 ? 'warning' : 'info',
            actionUrl: '/invoicing',
            companyId: $invoice->company_id,
            data: [
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'days_overdue' => $daysOverdue,
            ],
        );

        $this->audit->record('invoicing.dunning.sent', 'invoice', $invoice->id, null, [
            'invoice_number' => $invoice->invoice_number,
            'contact_name' => $contactName,
            'amount_due' => $amountDue,
            'days_overdue' => $daysOverdue,
            'note' => $note,
        ]);

        return [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'contact_name' => $contactName,
            'due_date' => $invoice->due_date?->toDateString(),
            'amount_due' => $amountDue,
            'days_overdue' => $daysOverdue,
        ];
    }

    public function printable(string $id): JsonResponse
    {
        $this->ensureEnabled();
        $invoice = Invoice::query()->with(['contact', 'lines'])->findOrFail($id);
        $company = $this->context->company();

        $rows = '';
        foreach ($invoice->lines as $l) {
            $desc = e($l->description);
            $qty = number_format((float) $l->quantity, 2);
            $price = number_format((float) $l->unit_price, 2);
            $total = number_format((float) $l->line_total, 2);
            $rows .= "<tr><td>{$desc}</td><td>{$qty}</td><td>{$price}</td><td>{$total}</td></tr>";
        }

        $html = "<!doctype html><html><head><meta charset='utf-8'><title>" . e($invoice->invoice_number) . "</title>"
            . "<style>body{font-family:sans-serif;padding:32px;color:#0f172a}table{width:100%;border-collapse:collapse;margin-top:24px}th,td{border-bottom:1px solid #e2e8f0;padding:8px;text-align:left}</style></head><body>"
            . "<h1>" . e($company->name) . "</h1>"
            . "<h2>" . e($invoice->invoice_number) . " (" . e($invoice->status) . ")</h2>"
            . "<p>Bill To: " . e($invoice->contact?->name ?? '') . " · Issue: " . e($invoice->issue_date->format('Y-m-d')) . " · Due: " . e($invoice->due_date->format('Y-m-d')) . "</p>"
            . "<table><thead><tr><th>Description</th><th>Qty</th><th>Unit Price</th><th>Line Total</th></tr></thead><tbody>{$rows}</tbody></table>"
            . "<h3>Total: " . e($invoice->currency_code) . " " . number_format((float) $invoice->grand_total, 2) . " (Due: " . number_format((float) $invoice->amount_due, 2) . ")</h3>"
            . "</body></html>";

        return response()->json(['data' => ['invoice_number' => $invoice->invoice_number, 'html' => $html]]);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'invoicing')) {
            throw new DomainException('Invoicing module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

<?php

namespace App\Modules\Contacts\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Purchase\Models\PurchaseOrder;
use App\Modules\Sales\Models\SalesOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContactsController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly AuditLogService $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $role = $request->query('role'); // customer | supplier

        $contacts = Contact::query()
            ->when($role === 'customer', fn ($q) => $q->where('is_customer', true))
            ->when($role === 'supplier', fn ($q) => $q->where('is_supplier', true))
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $contacts]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $this->ensureEnabled();
        $role = $request->query('role');

        $contacts = Contact::query()
            ->when($role === 'customer', fn ($q) => $q->where('is_customer', true))
            ->when($role === 'supplier', fn ($q) => $q->where('is_supplier', true))
            ->orderBy('name')
            ->get();

        $rows = $contacts->map(fn (Contact $c) => [
            $c->name,
            $c->type,
            $c->is_customer ? 'Yes' : 'No',
            $c->is_supplier ? 'Yes' : 'No',
            $c->email ?? '',
            $c->phone ?? '',
            $c->currency_code,
            (string) $c->payment_terms_days,
            Decimal::round((string) ($c->credit_limit ?? '0'), 2),
        ])->all();

        $this->audit->record('contacts.exported', 'contact', $this->context->company()->id, null, [
            'row_count' => count($rows),
            'role' => $role,
        ]);

        return CsvExport::streamDownload(
            'contacts-'.now()->format('Y-m-d').'.csv',
            ['Name', 'Type', 'Customer', 'Supplier', 'Email', 'Phone', 'Currency', 'Payment Terms Days', 'Credit Limit'],
            $rows,
        );
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'type' => ['required', 'in:company,individual'],
            'is_customer' => ['boolean'],
            'is_supplier' => ['boolean'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:64'],
            'tax_id' => ['nullable', 'string', 'max:64'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'currency_code' => ['nullable', 'string', 'size:3'],
            'payment_terms_days' => ['integer', 'min:0', 'max:365'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'addresses' => ['nullable', 'array'],
        ]);

        // Duplicate email warning/block inside active company
        if (! empty($data['email']) && Contact::query()->where('email', mb_strtolower($data['email']))->exists()) {
            throw new DomainException('A contact with this email already exists in the active company.', 'DUPLICATE_CONTACT', 422);
        }

        $contact = Contact::query()->create([
            ...$data,
            'email' => isset($data['email']) ? mb_strtolower($data['email']) : null,
            'currency_code' => strtoupper($data['currency_code'] ?? $this->context->company()?->currency_code ?? 'USD'),
            'credit_limit' => Decimal::normalize((string) ($data['credit_limit'] ?? '0')),
        ]);

        $this->audit->record('contacts.created', 'contact', $contact->id, null, ['name' => $contact->name]);

        return response()->json(['data' => $contact], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $contact = Contact::query()->findOrFail($id);

        $data = $request->validate([
            'type' => ['sometimes', 'in:company,individual'],
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['nullable', 'email'],
            'phone' => ['nullable', 'string', 'max:64'],
            'tax_id' => ['nullable', 'string', 'max:64'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'currency_code' => ['nullable', 'string', 'size:3'],
            'is_customer' => ['sometimes', 'boolean'],
            'is_supplier' => ['sometimes', 'boolean'],
            'payment_terms_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'credit_limit' => ['sometimes', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'addresses' => ['nullable', 'array'],
        ]);

        if (isset($data['credit_limit'])) {
            $data['credit_limit'] = Decimal::normalize((string) $data['credit_limit']);
        }
        $old = $contact->only(array_keys($data));
        $contact->update($data);

        $this->audit->record('contacts.updated', 'contact', $contact->id, $old, $data);

        return response()->json(['data' => $contact->fresh()]);
    }

    public function statement(string $id): JsonResponse
    {
        $this->ensureEnabled();
        $contact = Contact::query()->findOrFail($id);

        $invoices = Invoice::query()
            ->where('contact_id', $contact->id)
            ->orderByDesc('issue_date')
            ->get(['id', 'invoice_number', 'invoice_type', 'status', 'issue_date', 'due_date', 'grand_total', 'amount_paid', 'amount_due']);

        $payments = Payment::query()
            ->where('contact_id', $contact->id)
            ->orderByDesc('payment_date')
            ->get(['id', 'payment_number', 'direction', 'payment_date', 'amount', 'method', 'status']);

        $salesOrders = SalesOrder::query()
            ->where('contact_id', $contact->id)
            ->orderByDesc('order_date')
            ->limit(20)
            ->get(['id', 'order_number', 'status', 'order_date', 'grand_total']);

        $purchaseOrders = PurchaseOrder::query()
            ->where('supplier_id', $contact->id)
            ->orderByDesc('order_date')
            ->limit(20)
            ->get(['id', 'po_number', 'status', 'order_date', 'grand_total']);

        $openAr = '0.000000';
        $openAp = '0.000000';
        $totalBilled = '0.000000';

        foreach ($invoices as $inv) {
            if ($inv->invoice_type === 'customer_invoice') {
                $totalBilled = Decimal::add($totalBilled, (string) $inv->grand_total);
                if (in_array($inv->status, ['posted', 'partial'], true)) {
                    $openAr = Decimal::add($openAr, (string) $inv->amount_due);
                }
            } elseif ($inv->invoice_type === 'supplier_bill' && in_array($inv->status, ['posted', 'partial'], true)) {
                $openAp = Decimal::add($openAp, (string) $inv->amount_due);
            }
        }

        $totalPaid = $payments->reduce(
            fn (string $carry, Payment $p) => $p->direction === 'inbound' ? Decimal::add($carry, (string) $p->amount) : $carry,
            '0.000000',
        );

        $creditLimit = (string) ($contact->credit_limit ?? '0');
        $availableCredit = null;
        if (Decimal::comp($creditLimit, '0') > 0) {
            $diff = Decimal::sub($creditLimit, $openAr);
            $availableCredit = Decimal::comp($diff, '0') < 0 ? '0.00' : Decimal::round($diff, 2);
        }

        return response()->json([
            'data' => [
                'contact' => $contact,
                'summary' => [
                    'open_receivable' => Decimal::round($openAr, 2),
                    'open_payable' => Decimal::round($openAp, 2),
                    'total_billed' => Decimal::round($totalBilled, 2),
                    'total_paid' => Decimal::round($totalPaid, 2),
                    'credit_limit' => Decimal::round($creditLimit, 2),
                    'available_credit' => $availableCredit,
                ],
                'invoices' => $invoices,
                'payments' => $payments,
                'sales_orders' => $salesOrders,
                'purchase_orders' => $purchaseOrders,
            ],
        ]);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'contacts')) {
            throw new DomainException('Contacts module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Decimal;
use App\Core\Shared\DomainEventDispatcher;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Invoicing\Models\InvoiceLine;
use App\Modules\Invoicing\Services\InvoiceService;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Modules\Sales\Models\SalesSubscription;
use App\Modules\Sales\Services\SalesOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly InventoryService $inventory,
        private readonly AuditLogService $audit,
        private readonly SalesOrderService $salesOrders,
        private readonly InvoiceService $invoices,
        private readonly DomainEventDispatcher $events,
    ) {}

    public function index(): JsonResponse
    {
        $this->ensureEnabled();

        return response()->json([
            'data' => SalesOrder::query()
                ->with(['contact:id,name,email', 'lines.product:id,sku,name,uom'])
                ->orderByDesc('created_at')
                ->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'contact_id' => ['required', 'uuid'],
            'opportunity_id' => ['nullable', 'uuid'],
            'warehouse_id' => ['nullable', 'uuid'],
            'order_date' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $company = $this->context->company();
        $contact = Contact::query()->findOrFail($data['contact_id']);
        $warehouse = ! empty($data['warehouse_id'])
            ? Warehouse::query()->findOrFail($data['warehouse_id'])
            : $this->inventory->ensureDefaultWarehouse($company);

        $order = $this->salesOrders->createQuotation(
            company: $company,
            contact: $contact,
            rawLines: $data['lines'],
            actor: $request->user(),
            warehouse: $warehouse,
            opportunityId: $data['opportunity_id'] ?? null,
            orderDate: $data['order_date'] ?? null,
            validUntil: $data['valid_until'] ?? null,
            notes: $data['notes'] ?? null,
        );

        return response()->json(['data' => $order], 201);
    }

    public function revise(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $order = SalesOrder::query()->with('lines')->findOrFail($id);
        if ($order->status !== 'draft') {
            throw new DomainException('Only draft quotations can be revised.', 'INVALID_ORDER_STATE', 422);
        }

        $data = $request->validate([
            'notes' => ['nullable', 'string'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $oldVersion = ['version' => $order->version, 'grand_total' => $order->grand_total];

        $updated = DB::transaction(function () use ($order, $data) {
            $calc = $this->salesOrders->computeOrderLines($data['lines'], $order->contact_id);
            $grandTotal = Decimal::add($calc['subtotal'], $calc['tax_total']);

            $order->lines()->delete();
            foreach ($calc['lines'] as $cl) {
                SalesOrderLine::query()->create(['sales_order_id' => $order->id, ...$cl]);
            }

            $order->update([
                'version' => $order->version + 1,
                'subtotal' => $calc['subtotal'],
                'tax_total' => $calc['tax_total'],
                'grand_total' => $grandTotal,
                'notes' => $data['notes'] ?? $order->notes,
            ]);

            return $order->fresh()->load('contact', 'lines.product');
        });

        $this->audit->record(
            'sales.quote.revised',
            'sales_order',
            $order->id,
            $oldVersion,
            ['version' => $updated->version, 'grand_total' => $updated->grand_total],
        );

        return response()->json(['data' => $updated]);
    }

    public function confirm(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $order = SalesOrder::query()->with('lines.product')->findOrFail($id);
        $confirmed = $this->confirmOrderInternal($order, $request->user());

        $this->audit->record('sales.order.confirmed', 'sales_order', $order->id, null, ['order_number' => $order->order_number]);

        return response()->json(['data' => $confirmed]);
    }

    public function accept(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'accepted_by' => ['required', 'string', 'max:120'],
            'acceptance_note' => ['nullable', 'string', 'max:255'],
        ]);

        $order = SalesOrder::query()->with('lines.product')->findOrFail($id);
        $noteLine = 'Electronically accepted by '.$data['accepted_by']
            .($data['acceptance_note'] ? " ({$data['acceptance_note']})" : '')
            .' at '.now()->toIso8601String();

        $confirmed = $this->confirmOrderInternal($order, $request->user(), $noteLine);

        $this->audit->record(
            'sales.quote.accepted',
            'sales_order',
            $order->id,
            null,
            ['order_number' => $order->order_number, 'accepted_by' => $data['accepted_by'], 'version' => $confirmed->version],
        );

        return response()->json(['data' => $confirmed]);
    }

    private function confirmOrderInternal(SalesOrder $order, ?User $actor, ?string $acceptanceNote = null): SalesOrder
    {
        if (! in_array($order->status, ['draft', 'sent', 'approved'], true)) {
            throw new DomainException('Only draft/sent quotations can be confirmed.', 'INVALID_ORDER_STATE', 422);
        }

        $order->loadMissing('contact');
        if ($order->contact && Decimal::comp((string) $order->contact->credit_limit, '0') > 0) {
            $openAr = Invoice::query()
                ->where('contact_id', $order->contact_id)
                ->where('invoice_type', 'customer_invoice')
                ->whereIn('status', ['posted', 'partial'])
                ->get(['amount_due'])
                ->reduce(fn (string $carry, Invoice $inv) => Decimal::add($carry, (string) $inv->amount_due), '0.000000');

            $projected = Decimal::add($openAr, (string) $order->grand_total);
            if (Decimal::comp($projected, (string) $order->contact->credit_limit) > 0) {
                $limitFmt = Decimal::round((string) $order->contact->credit_limit, 2);
                $openFmt = Decimal::round($openAr, 2);
                $orderFmt = Decimal::round((string) $order->grand_total, 2);
                throw new DomainException(
                    "Order exceeds customer credit limit ({$limitFmt}). Open AR: {$openFmt}, Order: {$orderFmt}.",
                    'CREDIT_LIMIT_EXCEEDED',
                    422,
                );
            }
        }

        $warehouse = $order->warehouse_id
            ? Warehouse::query()->findOrFail($order->warehouse_id)
            : $this->inventory->ensureDefaultWarehouse($this->context->company());

        DB::transaction(function () use ($order, $warehouse, $actor, $acceptanceNote) {
            foreach ($order->lines as $line) {
                if ($line->product) {
                    $this->inventory->reserve($line->product, $warehouse, $line->quantity);
                }
            }

            $notes = $acceptanceNote
                ? trim(($order->notes ? $order->notes."\n" : '').$acceptanceNote)
                : $order->notes;

            $order->update([
                'status' => 'confirmed',
                'approved_by' => $actor?->id,
                'confirmed_at' => now(),
                'notes' => $notes,
            ]);
        });

        $this->events->dispatch('sales.order.confirmed', [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'grand_total' => (string) $order->grand_total,
            'status' => 'confirmed',
        ], $this->context->company(), $actor);

        return $order->fresh()->load('contact', 'lines.product');
    }

    /**
     * @return array{subtotal: string, tax_total: string, lines: list<array<string, mixed>>}
     */
    public function deliver(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $order = SalesOrder::query()->with('lines.product')->findOrFail($id);
        if (! in_array($order->status, ['confirmed', 'partially_delivered'], true)) {
            throw new DomainException('Sales order must be confirmed or partially delivered before delivery.', 'INVALID_ORDER_STATE', 422);
        }

        $data = $request->validate([
            'lines' => ['nullable', 'array', 'min:1'],
            'lines.*.line_id' => ['required_with:lines', 'uuid'],
            'lines.*.deliver_quantity' => ['required_with:lines', 'numeric', 'gt:0'],
        ]);

        $requestedByLine = [];
        if (! empty($data['lines'])) {
            foreach ($data['lines'] as $item) {
                $requestedByLine[$item['line_id']] = Decimal::normalize((string) $item['deliver_quantity']);
            }
        }

        $warehouse = $order->warehouse_id
            ? Warehouse::query()->findOrFail($order->warehouse_id)
            : $this->inventory->ensureDefaultWarehouse($this->context->company());

        $newStatus = DB::transaction(function () use ($order, $warehouse, $request, $requestedByLine) {
            foreach ($order->lines as $line) {
                $remaining = Decimal::sub($line->quantity, $line->delivered_quantity);
                if (Decimal::comp($remaining, '0') <= 0) {
                    continue;
                }

                if ($requestedByLine !== []) {
                    if (! isset($requestedByLine[$line->id])) {
                        continue;
                    }
                    $delivQty = $requestedByLine[$line->id];
                    if (Decimal::comp($delivQty, $remaining) > 0) {
                        throw new DomainException(
                            "Delivery quantity ({$delivQty}) exceeds remaining quantity ({$remaining}) for {$line->description}.",
                            'OVER_DELIVERY_QUANTITY',
                            422,
                        );
                    }
                } else {
                    $delivQty = $remaining;
                }

                if ($line->product && $line->product->product_type === 'storable') {
                    $this->inventory->recordMove(
                        product: $line->product,
                        warehouse: $warehouse,
                        moveType: 'delivery',
                        quantityDelta: Decimal::mul($delivQty, '-1'),
                        reference: "DEL-{$order->order_number}",
                        unitCost: $line->product->cost_price,
                        sourceType: 'sales_order',
                        sourceId: $order->id,
                        notes: "Delivery for {$order->order_number}",
                        actor: $request->user(),
                    );
                }

                $line->update(['delivered_quantity' => Decimal::add($line->delivered_quantity, $delivQty)]);
            }

            $order->load('lines');
            $allDelivered = $order->lines->every(
                fn (SalesOrderLine $l) => Decimal::comp((string) $l->delivered_quantity, (string) $l->quantity) >= 0,
            );
            $status = $allDelivered ? 'delivered' : 'partially_delivered';
            $order->update(['status' => $status]);

            return $status;
        });

        $this->audit->record('sales.order.delivered', 'sales_order', $order->id, null, [
            'order_number' => $order->order_number,
            'status' => $newStatus,
        ]);

        return response()->json(['data' => $order->fresh()->load('contact', 'lines.product')]);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $order = SalesOrder::query()->with('lines.product')->findOrFail($id);
        if (! in_array($order->status, ['draft', 'sent', 'approved', 'confirmed', 'partially_delivered'], true)) {
            throw new DomainException(
                'Completed, invoiced, or already cancelled sales orders cannot be cancelled.',
                'INVALID_ORDER_STATE',
                422,
            );
        }

        $previous = $order->status;
        $shouldRelease = in_array($previous, ['confirmed', 'partially_delivered'], true);
        $warehouse = $order->warehouse_id
            ? Warehouse::query()->findOrFail($order->warehouse_id)
            : $this->inventory->ensureDefaultWarehouse($this->context->company());

        DB::transaction(function () use ($order, $warehouse, $shouldRelease) {
            if ($shouldRelease) {
                foreach ($order->lines as $line) {
                    $remaining = Decimal::sub((string) $line->quantity, (string) $line->delivered_quantity);
                    if ($line->product && Decimal::comp($remaining, '0') > 0) {
                        $this->inventory->releaseReservation($line->product, $warehouse, $remaining);
                    }
                }
            }

            $order->update(['status' => 'cancelled']);
        });

        $this->audit->record('sales.order.cancelled', 'sales_order', $order->id, ['status' => $previous], [
            'order_number' => $order->order_number,
            'reservations_released' => $shouldRelease,
        ]);

        return response()->json(['data' => $order->fresh()->load('contact', 'lines.product')]);
    }

    public function exportOrdersCsv(): StreamedResponse
    {
        $this->ensureEnabled();
        $orders = SalesOrder::query()->with(['contact:id,name', 'lines'])->orderByDesc('created_at')->get();

        $rows = $orders->map(fn (SalesOrder $o) => [
            $o->order_number,
            'v'.($o->version ?? 1),
            $o->contact?->name ?? '',
            $o->order_date?->toDateString() ?? '',
            $o->status,
            $o->currency_code,
            Decimal::round((string) $o->subtotal, 2),
            Decimal::round((string) $o->tax_total, 2),
            Decimal::round((string) $o->grand_total, 2),
            (string) $o->lines->count(),
        ])->all();

        $this->audit->record('sales.orders.exported', 'sales_order', null, null, [
            'row_count' => count($rows),
        ]);

        return CsvExport::streamDownload(
            'sales-orders-'.now()->format('Y-m-d').'.csv',
            ['Order #', 'Version', 'Customer', 'Order Date', 'Status', 'Currency', 'Subtotal', 'Tax Total', 'Grand Total', 'Lines'],
            $rows,
        );
    }

    public function createInvoice(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $order = SalesOrder::query()->with(['lines', 'contact'])->findOrFail($id);
        if (! in_array($order->status, ['confirmed', 'partially_delivered', 'delivered'], true)) {
            throw new DomainException('Order must be confirmed or delivered to generate an invoice.', 'INVALID_ORDER_STATE', 422);
        }

        $company = $this->context->company();
        $termsDays = max(0, (int) ($order->contact?->payment_terms_days ?: 30));

        $invoice = DB::transaction(function () use ($order, $company, $termsDays) {
            $seq = Invoice::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;
            $invNumber = sprintf('INV-%s-%05d', now()->format('Y'), $seq);

            $invoice = Invoice::query()->create([
                'invoice_number' => $invNumber,
                'invoice_type' => 'customer_invoice',
                'contact_id' => $order->contact_id,
                'sales_order_id' => $order->id,
                'status' => 'draft',
                'issue_date' => now()->toDateString(),
                'due_date' => now()->addDays($termsDays)->toDateString(),
                'currency_code' => $order->currency_code,
                'subtotal' => $order->subtotal,
                'tax_total' => $order->tax_total,
                'grand_total' => $order->grand_total,
                'amount_paid' => '0.000000',
                'amount_due' => $order->grand_total,
                'notes' => "Generated from {$order->order_number}",
            ]);

            foreach ($order->lines as $line) {
                InvoiceLine::query()->create([
                    'invoice_id' => $invoice->id,
                    'product_id' => $line->product_id,
                    'description' => $line->description,
                    'quantity' => $line->quantity,
                    'unit_price' => $line->unit_price,
                    'tax_rate_percent' => $line->tax_rate_percent,
                    'line_subtotal' => $line->line_subtotal,
                    'line_tax' => $line->line_tax,
                    'line_total' => $line->line_total,
                ]);
                $line->update(['invoiced_quantity' => $line->quantity]);
            }

            $order->update(['status' => 'invoiced']);

            return $invoice;
        });

        $this->audit->record('sales.order.invoiced', 'sales_order', $order->id, null, ['invoice_number' => $invoice->invoice_number]);

        return response()->json(['data' => $invoice->load('lines', 'contact')], 201);
    }

    public function returnOrder(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $order = SalesOrder::query()->with(['contact', 'lines.product'])->findOrFail($id);
        if (! in_array($order->status, ['partially_delivered', 'delivered', 'invoiced'], true)) {
            throw new DomainException(
                'Only delivered or invoiced sales orders can be returned via RMA.',
                'INVALID_ORDER_STATE',
                422,
            );
        }

        $data = $request->validate([
            'issue_credit_note' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $company = $this->context->company();
        $warehouse = $order->warehouse_id
            ? Warehouse::query()->findOrFail($order->warehouse_id)
            : $this->inventory->ensureDefaultWarehouse($company);

        $creditNote = DB::transaction(function () use ($order, $company, $warehouse, $data, $request) {
            foreach ($order->lines as $line) {
                $returnQty = Decimal::comp((string) $line->delivered_quantity, '0') > 0
                    ? (string) $line->delivered_quantity
                    : (string) $line->quantity;

                if (Decimal::comp($returnQty, '0') > 0 && $line->product && $line->product->product_type === 'storable') {
                    $this->inventory->recordMove(
                        product: $line->product,
                        warehouse: $warehouse,
                        moveType: 'return_in',
                        quantityDelta: $returnQty,
                        reference: "RMA-{$order->order_number}",
                        unitCost: $line->product->cost_price,
                        sourceType: 'sales_return',
                        sourceId: $order->id,
                        notes: $data['notes'] ?? "Customer RMA return for {$order->order_number}",
                        actor: $request->user(),
                    );
                }
            }

            $memo = $data['notes'] ?? 'Customer RMA return';
            $order->update([
                'status' => 'cancelled',
                'notes' => trim(($order->notes ? $order->notes.' | ' : '').$memo),
            ]);

            $issueCredit = (bool) ($data['issue_credit_note'] ?? true);
            if (! $issueCredit) {
                return null;
            }

            $postedInvoice = Invoice::query()
                ->where('sales_order_id', $order->id)
                ->whereIn('status', ['posted', 'partial', 'paid'])
                ->first();

            if ($postedInvoice) {
                return $this->invoices->createReversalNote(
                    source: $postedInvoice,
                    company: $company,
                    actor: $request->user(),
                    postImmediately: true,
                    notes: $memo,
                );
            }

            $creditLines = $order->lines->map(fn (SalesOrderLine $l) => [
                'description' => "RMA Return: {$l->description}",
                'quantity' => $l->quantity,
                'unit_price' => $l->unit_price,
                'tax_rate_percent' => $l->tax_rate_percent,
            ])->all();

            return $this->invoices->createInvoice(
                company: $company,
                contact: $order->contact,
                invoiceType: 'customer_credit_note',
                lines: $creditLines,
                notes: "RMA Credit Note for {$order->order_number}",
                actor: $request->user(),
                postImmediately: true,
                salesOrderId: $order->id,
            );
        });

        $this->audit->record('sales.order.returned', 'sales_order', $order->id, null, [
            'order_number' => $order->order_number,
            'credit_note_id' => $creditNote?->id,
        ]);

        return response()->json([
            'data' => [
                'order' => $order->fresh()->load('contact', 'lines.product'),
                'credit_note' => $creditNote,
            ],
        ]);
    }

    public function subscriptions(): JsonResponse
    {
        $this->ensureEnabled();

        $subs = SalesSubscription::query()
            ->with('contact:id,name,email')
            ->orderByDesc('created_at')
            ->get();

        $mrr = '0.000000';
        foreach ($subs as $s) {
            if ($s->status !== 'active') {
                continue;
            }
            $monthly = match ($s->billing_cycle) {
                'quarterly' => Decimal::div((string) $s->recurring_amount, '3'),
                'annual' => Decimal::div((string) $s->recurring_amount, '12'),
                default => (string) $s->recurring_amount,
            };
            $mrr = Decimal::add($mrr, $monthly);
        }

        return response()->json([
            'data' => [
                'subscriptions' => $subs,
                'mrr' => Decimal::round($mrr, 2),
                'active_count' => $subs->where('status', 'active')->count(),
            ],
        ]);
    }

    public function storeSubscription(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'contact_id' => ['required', 'uuid'],
            'plan_name' => ['required', 'string', 'max:255'],
            'billing_cycle' => ['required', 'in:monthly,quarterly,annual'],
            'recurring_amount' => ['required', 'numeric', 'gt:0'],
            'tax_rate_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'next_billing_date' => ['nullable', 'date'],
        ]);

        $company = $this->context->company();
        $contact = Contact::query()->findOrFail($data['contact_id']);
        $seq = SalesSubscription::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;

        $sub = SalesSubscription::query()->create([
            'contact_id' => $contact->id,
            'subscription_number' => sprintf('SUB-%s-%05d', now()->format('Y'), $seq),
            'plan_name' => $data['plan_name'],
            'billing_cycle' => $data['billing_cycle'],
            'recurring_amount' => Decimal::normalize((string) $data['recurring_amount']),
            'tax_rate_percent' => Decimal::normalize((string) ($data['tax_rate_percent'] ?? '0')),
            'currency_code' => $company->currency_code,
            'status' => 'active',
            'next_billing_date' => $data['next_billing_date'] ?? now()->toDateString(),
            'cycles_billed' => 0,
        ]);

        return response()->json(['data' => $sub->load('contact:id,name,email')], 201);
    }

    public function updateSubscriptionStatus(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $sub = SalesSubscription::query()->findOrFail($id);
        $data = $request->validate(['status' => ['required', 'in:active,paused,cancelled']]);
        $sub->update(['status' => $data['status']]);

        return response()->json(['data' => $sub->fresh()->load('contact:id,name,email')]);
    }

    public function billSubscription(string $id): JsonResponse
    {
        $this->ensureEnabled();
        $company = $this->context->company();

        $result = DB::transaction(function () use ($id, $company) {
            /** @var SalesSubscription $sub */
            $sub = SalesSubscription::query()->lockForUpdate()->findOrFail($id);
            if ($sub->status !== 'active') {
                throw new DomainException('Only active subscriptions can be billed.', 'SUBSCRIPTION_NOT_ACTIVE', 422);
            }

            $seq = Invoice::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;
            $subTotal = Decimal::round((string) $sub->recurring_amount, 2);
            $taxTotal = Decimal::round(Decimal::div(Decimal::mul($subTotal, (string) $sub->tax_rate_percent), '100'), 2);
            $grand = Decimal::add($subTotal, $taxTotal);

            $invoice = Invoice::query()->create([
                'invoice_number' => sprintf('INV-%s-%05d', now()->format('Y'), $seq),
                'invoice_type' => 'customer_invoice',
                'contact_id' => $sub->contact_id,
                'status' => 'draft',
                'issue_date' => now()->toDateString(),
                'due_date' => now()->addDays(14)->toDateString(),
                'currency_code' => $sub->currency_code,
                'subtotal' => Decimal::normalize($subTotal),
                'tax_total' => Decimal::normalize($taxTotal),
                'grand_total' => $grand,
                'amount_paid' => '0.000000',
                'amount_due' => $grand,
                'notes' => "Recurring cycle billing for {$sub->subscription_number} ({$sub->plan_name})",
            ]);

            InvoiceLine::query()->create([
                'invoice_id' => $invoice->id,
                'description' => "{$sub->plan_name} ({$sub->billing_cycle})",
                'quantity' => '1.000000',
                'unit_price' => Decimal::normalize($subTotal),
                'tax_rate_percent' => $sub->tax_rate_percent,
                'line_subtotal' => Decimal::normalize($subTotal),
                'line_tax' => Decimal::normalize($taxTotal),
                'line_total' => $grand,
            ]);

            $nextDate = match ($sub->billing_cycle) {
                'quarterly' => $sub->next_billing_date->copy()->addMonths(3),
                'annual' => $sub->next_billing_date->copy()->addYear(),
                default => $sub->next_billing_date->copy()->addMonth(),
            };

            $sub->update([
                'next_billing_date' => $nextDate->toDateString(),
                'last_billed_at' => now(),
                'cycles_billed' => $sub->cycles_billed + 1,
            ]);

            return ['subscription' => $sub->fresh()->load('contact:id,name,email'), 'invoice' => $invoice->load('lines', 'contact')];
        });

        $this->audit->record('sales.subscription.billed', 'sales_subscription', $id, null, ['invoice_number' => $result['invoice']->invoice_number]);

        return response()->json(['data' => $result], 201);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'sales')) {
            throw new DomainException('Sales module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

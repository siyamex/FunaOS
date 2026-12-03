<?php

namespace App\Modules\Purchase\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Company;
use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Invoicing\Models\InvoiceLine;
use App\Modules\Invoicing\Services\InvoiceService;
use App\Modules\Products\Models\Product;
use App\Modules\Purchase\Models\PurchaseOrder;
use App\Modules\Purchase\Models\PurchaseOrderLine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PurchaseController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly InventoryService $inventory,
        private readonly AuditLogService $audit,
        private readonly InvoiceService $invoices,
    ) {}

    public function index(): JsonResponse
    {
        $this->ensureEnabled();

        return response()->json([
            'data' => PurchaseOrder::query()
                ->with(['supplier:id,name,email', 'lines.product:id,sku,name,uom'])
                ->orderByDesc('created_at')
                ->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'supplier_id' => ['required', 'uuid'],
            'warehouse_id' => ['nullable', 'uuid'],
            'order_date' => ['nullable', 'date'],
            'expected_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        $company = $this->context->company();
        $supplier = Contact::query()->findOrFail($data['supplier_id']);
        $warehouse = ! empty($data['warehouse_id'])
            ? Warehouse::query()->findOrFail($data['warehouse_id'])
            : $this->inventory->ensureDefaultWarehouse($company);

        $po = $this->createOrderInternal(
            company: $company,
            supplier: $supplier,
            warehouse: $warehouse,
            lines: $data['lines'],
            actor: $request->user(),
            orderDate: $data['order_date'] ?? null,
            expectedDate: $data['expected_date'] ?? null,
            notes: $data['notes'] ?? null,
        );

        $this->audit->record('purchase.order.created', 'purchase_order', $po->id, null, ['po_number' => $po->po_number]);

        return response()->json(['data' => $po->load('supplier', 'lines.product')], 201);
    }

    public function createFromReorder(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'supplier_id' => ['required', 'uuid'],
            'warehouse_id' => ['nullable', 'uuid'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['uuid'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $company = $this->context->company();
        $supplier = Contact::query()->findOrFail($data['supplier_id']);
        $warehouse = ! empty($data['warehouse_id'])
            ? Warehouse::query()->findOrFail($data['warehouse_id'])
            : $this->inventory->ensureDefaultWarehouse($company);

        $proposals = $this->inventory->reorderProposals($company->id);
        if (! empty($data['product_ids'])) {
            $wanted = array_flip($data['product_ids']);
            $proposals = array_values(array_filter($proposals, fn (array $p) => isset($wanted[$p['product_id']])));
        }

        if (count($proposals) === 0) {
            throw new DomainException('No products currently require reorder replenishment.', 'NO_REORDER_PROPOSALS', 422);
        }

        $lines = array_map(fn (array $p) => [
            'product_id' => $p['product_id'],
            'quantity' => $p['suggested_order_qty'],
        ], $proposals);

        $po = $this->createOrderInternal(
            company: $company,
            supplier: $supplier,
            warehouse: $warehouse,
            lines: $lines,
            actor: $request->user(),
            notes: $data['notes'] ?? 'Automated replenishment from low-stock reorder proposals',
        );

        $this->audit->record('purchase.order.reorder_generated', 'purchase_order', $po->id, null, [
            'po_number' => $po->po_number,
            'line_count' => count($lines),
        ]);

        return response()->json(['data' => $po->load('supplier', 'lines.product')], 201);
    }

    /**
     * @param  array<int, array{product_id: string, quantity: string|float|int, unit_cost?: string|float|int|null}>  $lines
     */
    private function createOrderInternal(
        Company $company,
        Contact $supplier,
        Warehouse $warehouse,
        array $lines,
        User $actor,
        ?string $orderDate = null,
        ?string $expectedDate = null,
        ?string $notes = null,
    ): PurchaseOrder {
        return DB::transaction(function () use ($company, $supplier, $warehouse, $lines, $actor, $orderDate, $expectedDate, $notes) {
            $seq = PurchaseOrder::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;
            $poNumber = sprintf('PO-%s-%05d', now()->format('Y'), $seq);

            $subtotal = '0.000000';
            $taxTotal = '0.000000';
            $computedLines = [];

            foreach ($lines as $l) {
                $product = Product::query()->findOrFail($l['product_id']);
                $qty = Decimal::normalize((string) $l['quantity']);
                $cost = Decimal::normalize((string) ($l['unit_cost'] ?? $product->cost_price));
                $taxPct = Decimal::normalize($product->tax_rate_percent);

                $lineSub = Decimal::round(Decimal::mul($qty, $cost), 2);
                $lineTax = Decimal::round(Decimal::div(Decimal::mul($lineSub, $taxPct), '100'), 2);
                $lineTotal = Decimal::add($lineSub, $lineTax);

                $subtotal = Decimal::add($subtotal, $lineSub);
                $taxTotal = Decimal::add($taxTotal, $lineTax);

                $computedLines[] = [
                    'product_id' => $product->id,
                    'description' => $product->name,
                    'quantity' => $qty,
                    'unit_cost' => $cost,
                    'tax_rate_percent' => $taxPct,
                    'line_subtotal' => Decimal::normalize($lineSub),
                    'line_tax' => Decimal::normalize($lineTax),
                    'line_total' => $lineTotal,
                ];
            }

            $po = PurchaseOrder::query()->create([
                'po_number' => $poNumber,
                'supplier_id' => $supplier->id,
                'warehouse_id' => $warehouse->id,
                'status' => 'request',
                'order_date' => $orderDate ?? now()->toDateString(),
                'expected_date' => $expectedDate ?? now()->addDays(7)->toDateString(),
                'currency_code' => $company->currency_code,
                'subtotal' => $subtotal,
                'tax_total' => $taxTotal,
                'grand_total' => Decimal::add($subtotal, $taxTotal),
                'notes' => $notes,
                'created_by' => $actor->id,
            ]);

            foreach ($computedLines as $cl) {
                PurchaseOrderLine::query()->create(['purchase_order_id' => $po->id, ...$cl]);
            }

            return $po;
        });
    }

    public function approve(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $po = PurchaseOrder::query()->findOrFail($id);
        if (! in_array($po->status, ['request', 'rfq'], true)) {
            throw new DomainException('Only purchase requests or RFQs can be approved.', 'INVALID_PO_STATE', 422);
        }

        $po->update([
            'status' => 'ordered',
            'approved_by' => $request->user()->id,
        ]);

        $this->audit->record('purchase.order.approved', 'purchase_order', $po->id, null, ['po_number' => $po->po_number]);

        return response()->json(['data' => $po->fresh()->load('supplier', 'lines.product')]);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $po = PurchaseOrder::query()->findOrFail($id);
        if (! in_array($po->status, ['request', 'rfq', 'ordered'], true)) {
            throw new DomainException(
                'Only unreceived purchase requests, RFQs, or open orders can be cancelled.',
                'INVALID_PO_STATE',
                422,
            );
        }

        $previous = $po->status;
        $po->update(['status' => 'cancelled']);

        $this->audit->record('purchase.order.cancelled', 'purchase_order', $po->id, ['status' => $previous], [
            'po_number' => $po->po_number,
        ]);

        return response()->json(['data' => $po->fresh()->load('supplier', 'lines.product')]);
    }

    public function exportOrdersCsv(): StreamedResponse
    {
        $this->ensureEnabled();
        $orders = PurchaseOrder::query()->with(['supplier:id,name', 'lines'])->orderByDesc('created_at')->get();

        $rows = $orders->map(fn (PurchaseOrder $po) => [
            $po->po_number,
            $po->supplier?->name ?? '',
            $po->order_date?->toDateString() ?? '',
            $po->expected_date?->toDateString() ?? '',
            $po->status,
            $po->currency_code,
            Decimal::round((string) $po->subtotal, 2),
            Decimal::round((string) $po->tax_total, 2),
            Decimal::round((string) $po->grand_total, 2),
            (string) $po->lines->count(),
        ])->all();

        $this->audit->record('purchase.orders.exported', 'purchase_order', null, null, [
            'row_count' => count($rows),
        ]);

        return CsvExport::streamDownload(
            'purchase-orders-'.now()->format('Y-m-d').'.csv',
            ['PO #', 'Supplier', 'Order Date', 'Expected Date', 'Status', 'Currency', 'Subtotal', 'Tax Total', 'Grand Total', 'Lines'],
            $rows,
        );
    }

    public function receive(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $po = PurchaseOrder::query()->with('lines.product')->findOrFail($id);
        if (! in_array($po->status, ['ordered', 'partially_received'], true)) {
            throw new DomainException('Purchase order must be ordered or partially received before receiving goods.', 'INVALID_PO_STATE', 422);
        }

        $data = $request->validate([
            'lines' => ['nullable', 'array', 'min:1'],
            'lines.*.line_id' => ['required_with:lines', 'uuid'],
            'lines.*.receive_quantity' => ['required_with:lines', 'numeric', 'gt:0'],
        ]);

        $requestedByLine = [];
        if (! empty($data['lines'])) {
            foreach ($data['lines'] as $item) {
                $requestedByLine[$item['line_id']] = Decimal::normalize((string) $item['receive_quantity']);
            }
        }

        $warehouse = $po->warehouse_id
            ? Warehouse::query()->findOrFail($po->warehouse_id)
            : $this->inventory->ensureDefaultWarehouse($this->context->company());

        $newStatus = DB::transaction(function () use ($po, $warehouse, $request, $requestedByLine) {
            foreach ($po->lines as $line) {
                $remaining = Decimal::sub($line->quantity, $line->received_quantity);
                if (Decimal::comp($remaining, '0') <= 0) {
                    continue;
                }

                if ($requestedByLine !== []) {
                    if (! isset($requestedByLine[$line->id])) {
                        continue;
                    }
                    $recvQty = $requestedByLine[$line->id];
                    if (Decimal::comp($recvQty, $remaining) > 0) {
                        throw new DomainException(
                            "Receive quantity ({$recvQty}) exceeds remaining quantity ({$remaining}) for {$line->description}.",
                            'OVER_RECEIPT_QUANTITY',
                            422,
                        );
                    }
                } else {
                    $recvQty = $remaining;
                }

                if ($line->product && $line->product->product_type === 'storable') {
                    $this->inventory->recordMove(
                        product: $line->product,
                        warehouse: $warehouse,
                        moveType: 'receipt',
                        quantityDelta: $recvQty,
                        reference: "GRN-{$po->po_number}",
                        unitCost: $line->unit_cost,
                        sourceType: 'purchase_order',
                        sourceId: $po->id,
                        notes: "Goods receipt for {$po->po_number}",
                        actor: $request->user(),
                    );
                }

                $line->update(['received_quantity' => Decimal::add($line->received_quantity, $recvQty)]);
            }

            $po->load('lines');
            $allReceived = $po->lines->every(
                fn (PurchaseOrderLine $l) => Decimal::comp((string) $l->received_quantity, (string) $l->quantity) >= 0,
            );
            $status = $allReceived ? 'received' : 'partially_received';
            $po->update(['status' => $status]);

            return $status;
        });

        $this->audit->record('purchase.order.received', 'purchase_order', $po->id, null, [
            'po_number' => $po->po_number,
            'status' => $newStatus,
        ]);

        return response()->json(['data' => $po->fresh()->load('supplier', 'lines.product')]);
    }

    public function createBill(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $po = PurchaseOrder::query()->with(['supplier', 'lines.product'])->findOrFail($id);
        $allowPartial = (bool) $request->boolean('allow_partial_bill', false);

        if ($po->status !== 'received' && ! ($allowPartial && $po->status === 'partially_received')) {
            throw new DomainException(
                '3-Way Match enforcement: Goods must be received before creating a supplier bill.',
                'THREE_WAY_MATCH_FAILED',
                422,
            );
        }

        $company = $this->context->company();

        $bill = DB::transaction(function () use ($po, $company, $allowPartial) {
            $seq = Invoice::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;
            $billNumber = sprintf('BILL-%s-%05d', now()->format('Y'), $seq);

            $billSubtotal = '0.000000';
            $billTax = '0.000000';
            $billLines = [];

            foreach ($po->lines as $line) {
                $targetQty = $allowPartial
                    ? Decimal::sub((string) $line->received_quantity, (string) $line->billed_quantity)
                    : (string) $line->received_quantity;

                if (! $allowPartial && Decimal::comp($line->received_quantity, $line->quantity) < 0) {
                    throw new DomainException("3-Way Match failed for {$line->description}: unreceived items.", 'THREE_WAY_MATCH_FAILED', 422);
                }

                if ($allowPartial && Decimal::comp($targetQty, '0') <= 0) {
                    continue;
                }

                $sub = Decimal::round(Decimal::mul($targetQty, (string) $line->unit_cost), 2);
                $tax = Decimal::round(Decimal::div(Decimal::mul($sub, (string) $line->tax_rate_percent), '100'), 2);
                $tot = Decimal::add($sub, $tax);

                $billSubtotal = Decimal::add($billSubtotal, $sub);
                $billTax = Decimal::add($billTax, $tax);

                $billLines[] = [
                    'source_line' => $line,
                    'bill_qty' => $targetQty,
                    'payload' => [
                        'product_id' => $line->product_id,
                        'description' => $line->description,
                        'quantity' => $targetQty,
                        'unit_price' => $line->unit_cost,
                        'tax_rate_percent' => $line->tax_rate_percent,
                        'line_subtotal' => Decimal::normalize($sub),
                        'line_tax' => Decimal::normalize($tax),
                        'line_total' => $tot,
                    ],
                ];
            }

            if ($billLines === []) {
                throw new DomainException('No unbilled received quantities remain on this purchase order.', 'THREE_WAY_MATCH_FAILED', 422);
            }

            $grandTotal = Decimal::add($billSubtotal, $billTax);
            $terms = max(0, (int) ($po->supplier?->payment_terms_days ?: 30));

            $bill = Invoice::query()->create([
                'invoice_number' => $billNumber,
                'invoice_type' => 'supplier_bill',
                'contact_id' => $po->supplier_id,
                'purchase_order_id' => $po->id,
                'status' => 'draft',
                'issue_date' => now()->toDateString(),
                'due_date' => now()->addDays($terms)->toDateString(),
                'currency_code' => $po->currency_code,
                'subtotal' => $billSubtotal,
                'tax_total' => $billTax,
                'grand_total' => $grandTotal,
                'amount_paid' => '0.000000',
                'amount_due' => $grandTotal,
                'notes' => "3-way matched from {$po->po_number}",
            ]);

            foreach ($billLines as $bl) {
                InvoiceLine::query()->create([
                    'invoice_id' => $bill->id,
                    ...$bl['payload'],
                ]);
                $bl['source_line']->update([
                    'billed_quantity' => Decimal::add((string) $bl['source_line']->billed_quantity, $bl['bill_qty']),
                ]);
            }

            $po->load('lines');
            $allBilled = $po->lines->every(fn (PurchaseOrderLine $l) => Decimal::comp((string) $l->billed_quantity, (string) $l->quantity) >= 0);
            if ($allBilled) {
                $po->update(['status' => 'billed']);
            }

            return $bill;
        });

        $this->audit->record('purchase.order.billed', 'purchase_order', $po->id, null, ['bill_number' => $bill->invoice_number]);

        return response()->json(['data' => $bill->load('lines', 'contact')], 201);
    }

    public function returnOrder(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $po = PurchaseOrder::query()->with(['supplier', 'lines.product'])->findOrFail($id);
        if (! in_array($po->status, ['partially_received', 'received', 'billed'], true)) {
            throw new DomainException(
                'Only received or billed purchase orders can be returned to vendor.',
                'INVALID_PO_STATE',
                422,
            );
        }

        $data = $request->validate([
            'issue_debit_note' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $company = $this->context->company();
        $warehouse = $po->warehouse_id
            ? Warehouse::query()->findOrFail($po->warehouse_id)
            : $this->inventory->ensureDefaultWarehouse($company);

        $debitNote = DB::transaction(function () use ($po, $company, $warehouse, $data, $request) {
            foreach ($po->lines as $line) {
                $returnQty = Decimal::comp((string) $line->received_quantity, '0') > 0
                    ? (string) $line->received_quantity
                    : (string) $line->quantity;

                if (Decimal::comp($returnQty, '0') > 0 && $line->product && $line->product->product_type === 'storable') {
                    $this->inventory->recordMove(
                        product: $line->product,
                        warehouse: $warehouse,
                        moveType: 'return_out',
                        quantityDelta: Decimal::mul($returnQty, '-1'),
                        reference: "RTV-{$po->po_number}",
                        unitCost: $line->unit_cost,
                        sourceType: 'purchase_return',
                        sourceId: $po->id,
                        notes: $data['notes'] ?? "Return to vendor for {$po->po_number}",
                        actor: $request->user(),
                    );
                }
            }

            $memo = $data['notes'] ?? 'Returned to vendor';
            $po->update([
                'status' => 'cancelled',
                'notes' => trim(($po->notes ? $po->notes.' | ' : '').$memo),
            ]);

            $issueDebit = (bool) ($data['issue_debit_note'] ?? true);
            if (! $issueDebit) {
                return null;
            }

            $postedBill = Invoice::query()
                ->where('purchase_order_id', $po->id)
                ->whereIn('status', ['posted', 'partial', 'paid'])
                ->first();

            if ($postedBill) {
                return $this->invoices->createReversalNote(
                    source: $postedBill,
                    company: $company,
                    actor: $request->user(),
                    postImmediately: true,
                    notes: $memo,
                );
            }

            $debitLines = $po->lines->map(fn (PurchaseOrderLine $l) => [
                'description' => "RTV Debit Note: {$l->description}",
                'quantity' => $l->quantity,
                'unit_price' => $l->unit_cost,
                'tax_rate_percent' => $l->tax_rate_percent,
            ])->all();

            return $this->invoices->createInvoice(
                company: $company,
                contact: $po->supplier,
                invoiceType: 'supplier_debit_note',
                lines: $debitLines,
                notes: "Vendor Debit Note for {$po->po_number}",
                actor: $request->user(),
                postImmediately: true,
                purchaseOrderId: $po->id,
            );
        });

        $this->audit->record('purchase.order.returned', 'purchase_order', $po->id, null, [
            'po_number' => $po->po_number,
            'debit_note_id' => $debitNote?->id,
        ]);

        return response()->json([
            'data' => [
                'order' => $po->fresh()->load('supplier', 'lines.product'),
                'debit_note' => $debitNote,
            ],
        ]);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'purchase')) {
            throw new DomainException('Purchase module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

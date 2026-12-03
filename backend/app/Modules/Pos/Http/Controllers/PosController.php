<?php

namespace App\Modules\Pos\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Invoicing\Models\InvoiceLine;
use App\Modules\Invoicing\Services\InvoiceService;
use App\Modules\Pos\Models\PosOrder;
use App\Modules\Pos\Models\PosShift;
use App\Modules\Products\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PosController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly InventoryService $inventory,
        private readonly AccountingService $accounting,
        private readonly AuditLogService $audit,
        private readonly InvoiceService $invoices,
    ) {}

    public function overview(): JsonResponse
    {
        $this->ensureEnabled();

        $shifts = PosShift::query()
            ->orderByDesc('opened_at')
            ->limit(10)
            ->get()
            ->map(fn (PosShift $s) => $this->summarizeShift($s));

        return response()->json([
            'data' => [
                'shifts' => $shifts,
                'orders' => PosOrder::query()->orderByDesc('created_at')->limit(30)->get(),
            ],
        ]);
    }

    public function openShift(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'terminal_code' => ['nullable', 'string', 'max:32'],
            'opening_cash' => ['nullable', 'numeric', 'min:0'],
        ]);

        $company = $this->context->company();
        $warehouse = $this->inventory->ensureDefaultWarehouse($company);

        $shift = PosShift::query()->create([
            'terminal_code' => strtoupper($data['terminal_code'] ?? 'POS-01'),
            'cashier_user_id' => $request->user()->id,
            'warehouse_id' => $warehouse->id,
            'status' => 'open',
            'opening_cash' => Decimal::normalize((string) ($data['opening_cash'] ?? '0')),
            'opened_at' => now(),
        ]);

        return response()->json(['data' => $this->summarizeShift($shift)], 201);
    }

    public function closeShift(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $shift = PosShift::query()->findOrFail($id);
        if ($shift->status === 'closed') {
            throw new DomainException('POS shift is already closed.', 'SHIFT_ALREADY_CLOSED', 422);
        }

        $data = $request->validate(['closing_cash' => ['required', 'numeric', 'min:0']]);

        $shift->update([
            'status' => 'closed',
            'closing_cash' => Decimal::normalize((string) $data['closing_cash']),
            'closed_at' => now(),
        ]);

        $zReport = $this->summarizeShift($shift->fresh());

        $this->audit->record('pos.shift.closed', 'pos_shift', $shift->id, null, [
            'terminal_code' => $shift->terminal_code,
            'expected_cash' => $zReport['z_report']['expected_cash'],
            'closing_cash' => $zReport['z_report']['closing_cash'],
            'cash_variance' => $zReport['z_report']['cash_variance'],
        ]);

        return response()->json(['data' => $zReport]);
    }

    public function exportShiftCsv(string $id): StreamedResponse
    {
        $this->ensureEnabled();
        $shift = PosShift::query()->findOrFail($id);
        $summary = $this->summarizeShift($shift)['z_report'];
        $orders = PosOrder::query()
            ->where('pos_shift_id', $shift->id)
            ->orderBy('created_at')
            ->get();

        $rows = $orders->map(fn (PosOrder $o) => [
            $o->receipt_number,
            $o->payment_method,
            Decimal::round((string) $o->subtotal, 2),
            Decimal::round((string) $o->tax_total, 2),
            Decimal::round((string) $o->grand_total, 2),
            $o->status,
            $o->created_at?->toIso8601String() ?? '',
        ])->all();

        $rows[] = [
            'Z-REPORT',
            "Cash {$summary['cash_sales']} / Card {$summary['card_sales']}",
            "Expected Cash: {$summary['expected_cash']}",
            'Closing: '.($summary['closing_cash'] ?? 'open'),
            $summary['total_sales'],
            'Variance: '.($summary['cash_variance'] ?? '0.00'),
            $shift->terminal_code,
        ];

        $this->audit->record('pos.shift.exported', 'pos_shift', $shift->id, null, [
            'terminal_code' => $shift->terminal_code,
            'order_count' => $summary['order_count'],
        ]);

        return CsvExport::streamDownload(
            strtolower($shift->terminal_code).'-z-report-'.now()->format('Y-m-d').'.csv',
            ['Receipt #', 'Payment Method', 'Subtotal', 'Tax Total', 'Grand Total', 'Status', 'Timestamp'],
            $rows,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function summarizeShift(PosShift $shift): array
    {
        $orders = PosOrder::query()
            ->where('pos_shift_id', $shift->id)
            ->get(['payment_method', 'cash_amount', 'card_amount', 'grand_total', 'refunded_amount', 'status']);

        $cashSales = '0.000000';
        $cardSales = '0.000000';
        $splitSales = '0.000000';

        foreach ($orders as $order) {
            if ($order->status === 'refunded') {
                continue;
            }
            $amt = (string) $order->grand_total;
            if ($order->payment_method === 'cash') {
                $cashSales = Decimal::add($cashSales, $amt);
            } elseif ($order->payment_method === 'card') {
                $cardSales = Decimal::add($cardSales, $amt);
            } else {
                $splitSales = Decimal::add($splitSales, $amt);
                if ($order->cash_amount !== null) {
                    $cashSales = Decimal::add($cashSales, (string) $order->cash_amount);
                }
                if ($order->card_amount !== null) {
                    $cardSales = Decimal::add($cardSales, (string) $order->card_amount);
                }
            }
        }

        $totalSales = Decimal::add(Decimal::add($cashSales, $cardSales), $splitSales);
        $expectedCash = Decimal::add((string) $shift->opening_cash, $cashSales);
        $closingCash = $shift->closing_cash !== null ? (string) $shift->closing_cash : null;
        $cashVariance = $closingCash !== null ? Decimal::sub($closingCash, $expectedCash) : null;

        return [
            ...$shift->toArray(),
            'z_report' => [
                'order_count' => $orders->count(),
                'cash_sales' => Decimal::round($cashSales, 2),
                'card_sales' => Decimal::round($cardSales, 2),
                'split_sales' => Decimal::round($splitSales, 2),
                'total_sales' => Decimal::round($totalSales, 2),
                'expected_cash' => Decimal::round($expectedCash, 2),
                'closing_cash' => $closingCash !== null ? Decimal::round($closingCash, 2) : null,
                'cash_variance' => $cashVariance !== null ? Decimal::round($cashVariance, 2) : null,
            ],
        ];
    }

    /**
     * Conflict-safe, idempotent checkout supporting offline-first POS retries.
     * Duplicate client_tx_id returns the original order without re-deducting stock or GL.
     */
    public function checkout(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'pos_shift_id' => ['required', 'uuid'],
            'client_tx_id' => ['required', 'string', 'max:64'],
            'payment_method' => ['required', 'in:cash,card,split'],
            'cash_amount' => ['nullable', 'numeric', 'min:0'],
            'card_amount' => ['nullable', 'numeric', 'min:0'],
            'contact_id' => ['nullable', 'uuid'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
        ]);

        $existing = PosOrder::query()->where('client_tx_id', $data['client_tx_id'])->first();
        if ($existing) {
            return response()->json(['data' => ['order' => $existing, 'idempotent_replay' => true]]);
        }

        $shift = PosShift::query()->findOrFail($data['pos_shift_id']);
        if ($shift->status !== 'open') {
            throw new DomainException('POS shift is closed.', 'SHIFT_CLOSED', 422);
        }

        $company = $this->context->company();
        $warehouse = Warehouse::query()->findOrFail($shift->warehouse_id);

        $contact = ! empty($data['contact_id'])
            ? Contact::query()->findOrFail($data['contact_id'])
            : Contact::query()->firstOrCreate(
                ['company_id' => $company->id, 'email' => 'walkin@pos.local'],
                [
                    'tenant_id' => $company->tenant_id,
                    'type' => 'individual',
                    'is_customer' => true,
                    'name' => 'Walk-in POS Customer',
                    'currency_code' => $company->currency_code,
                ],
            );

        $posOrder = DB::transaction(function () use ($data, $shift, $company, $warehouse, $contact, $request) {
            $subtotal = '0.000000';
            $taxTotal = '0.000000';
            $invoiceLines = [];

            $seq = PosOrder::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;
            $receiptNumber = sprintf('POS-%s-%05d', now()->format('Y'), $seq);

            foreach ($data['lines'] as $l) {
                $product = Product::query()->findOrFail($l['product_id']);
                $qty = Decimal::normalize((string) $l['quantity']);
                $lineSub = Decimal::round(Decimal::mul($qty, $product->sale_price), 2);
                $lineTax = Decimal::round(Decimal::div(Decimal::mul($lineSub, $product->tax_rate_percent), '100'), 2);
                $lineTotal = Decimal::add($lineSub, $lineTax);

                $subtotal = Decimal::add($subtotal, $lineSub);
                $taxTotal = Decimal::add($taxTotal, $lineTax);

                if ($product->product_type === 'storable') {
                    $this->inventory->recordMove(
                        product: $product,
                        warehouse: $warehouse,
                        moveType: 'delivery',
                        quantityDelta: Decimal::mul($qty, '-1'),
                        reference: $receiptNumber,
                        unitCost: $product->cost_price,
                        sourceType: 'pos_order',
                        sourceId: $data['client_tx_id'],
                        actor: $request->user(),
                    );
                }

                $invoiceLines[] = [
                    'product_id' => $product->id,
                    'description' => $product->name,
                    'quantity' => $qty,
                    'unit_price' => $product->sale_price,
                    'tax_rate_percent' => $product->tax_rate_percent,
                    'line_subtotal' => Decimal::normalize($lineSub),
                    'line_tax' => Decimal::normalize($lineTax),
                    'line_total' => $lineTotal,
                ];
            }

            $grand = Decimal::add($subtotal, $taxTotal);

            $invSeq = Invoice::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;
            $invoice = Invoice::query()->create([
                'invoice_number' => sprintf('INV-POS-%05d', $invSeq),
                'invoice_type' => 'customer_invoice',
                'contact_id' => $contact->id,
                'status' => 'draft',
                'issue_date' => now()->toDateString(),
                'due_date' => now()->toDateString(),
                'currency_code' => $company->currency_code,
                'subtotal' => $subtotal,
                'tax_total' => $taxTotal,
                'grand_total' => $grand,
                'amount_paid' => '0.000000',
                'amount_due' => $grand,
                'notes' => "POS Receipt {$receiptNumber}",
            ]);
            foreach ($invoiceLines as $il) {
                InvoiceLine::query()->create(['invoice_id' => $invoice->id, ...$il]);
            }

            $je = $this->accounting->postInvoiceJournal($invoice, $company, $request->user());
            $invoice->update(['status' => 'posted', 'journal_entry_id' => $je->id, 'posted_by' => $request->user()->id, 'posted_at' => now()]);

            $cashAmt = null;
            $cardAmt = null;
            if ($data['payment_method'] === 'split') {
                $cashAmt = Decimal::normalize((string) ($data['cash_amount'] ?? Decimal::round(Decimal::div($grand, '2'), 2)));
                $cardAmt = Decimal::normalize((string) ($data['card_amount'] ?? Decimal::sub($grand, $cashAmt)));
                if (Decimal::comp(Decimal::add($cashAmt, $cardAmt), $grand) !== 0) {
                    throw new DomainException('Split cash and card amounts must equal the order grand total.', 'INVALID_SPLIT_PAYMENT', 422);
                }
                if (Decimal::comp($cashAmt, '0') > 0) {
                    $this->accounting->registerPayment($company, $invoice->fresh(), $cashAmt, now()->toDateString(), 'cash', $receiptNumber.'-CASH', $request->user());
                }
                if (Decimal::comp($cardAmt, '0') > 0) {
                    $this->accounting->registerPayment($company, $invoice->fresh(), $cardAmt, now()->toDateString(), 'card', $receiptNumber.'-CARD', $request->user());
                }
            } else {
                $payMethod = $data['payment_method'] === 'cash' ? 'cash' : 'card';
                $this->accounting->registerPayment($company, $invoice->fresh(), $grand, now()->toDateString(), $payMethod, $receiptNumber, $request->user());
            }

            if ($contact->email !== 'walkin@pos.local') {
                $pointsEarned = (int) floor(((float) $grand) / 10);
                if ($pointsEarned > 0) {
                    $contact->increment('loyalty_points', $pointsEarned);
                }
            }

            $posOrder = PosOrder::query()->create([
                'pos_shift_id' => $shift->id,
                'client_tx_id' => $data['client_tx_id'],
                'receipt_number' => $receiptNumber,
                'contact_id' => $contact->id,
                'payment_method' => $data['payment_method'],
                'cash_amount' => $cashAmt,
                'card_amount' => $cardAmt,
                'subtotal' => $subtotal,
                'tax_total' => $taxTotal,
                'grand_total' => $grand,
                'invoice_id' => $invoice->id,
                'status' => 'completed',
            ]);

            $this->audit->record('pos.order.completed', 'pos_order', $posOrder->id, null, ['receipt' => $receiptNumber, 'grand_total' => $grand]);

            return $posOrder;
        });

        return response()->json(['data' => ['order' => $posOrder, 'idempotent_replay' => false]], 201);
    }

    public function refundOrder(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $order = PosOrder::query()->findOrFail($id);
        if ($order->status === 'refunded') {
            throw new DomainException('POS order has already been refunded.', 'POS_ALREADY_REFUNDED', 422);
        }

        $company = $this->context->company();
        $shift = PosShift::query()->findOrFail($order->pos_shift_id);
        $warehouse = Warehouse::query()->findOrFail($shift->warehouse_id);

        $updated = DB::transaction(function () use ($order, $company, $warehouse, $request) {
            if ($order->invoice_id) {
                $invoice = Invoice::query()->with(['contact', 'lines.product'])->find($order->invoice_id);
                if ($invoice) {
                    foreach ($invoice->lines as $line) {
                        if ($line->product && $line->product->product_type === 'storable') {
                            $this->inventory->recordMove(
                                product: $line->product,
                                warehouse: $warehouse,
                                moveType: 'return',
                                quantityDelta: (string) $line->quantity,
                                reference: 'RMA-'.$order->receipt_number,
                                unitCost: $line->product->cost_price,
                                sourceType: 'pos_refund',
                                sourceId: $order->id,
                                actor: $request->user(),
                            );
                        }
                    }

                    $this->invoices->createReversalNote(
                        source: $invoice,
                        company: $company,
                        actor: $request->user(),
                        postImmediately: true,
                        notes: "POS Refund for {$order->receipt_number}",
                    );
                }
            }

            $order->update([
                'status' => 'refunded',
                'refunded_amount' => $order->grand_total,
            ]);

            $this->audit->record('pos.order.refunded', 'pos_order', $order->id, null, [
                'receipt' => $order->receipt_number,
                'refunded_amount' => (string) $order->grand_total,
            ]);

            return $order->fresh();
        });

        return response()->json(['data' => $updated]);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'pos')) {
            throw new DomainException('POS module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

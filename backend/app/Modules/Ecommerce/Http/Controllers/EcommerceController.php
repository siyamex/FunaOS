<?php

namespace App\Modules\Ecommerce\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Ecommerce\Models\EcommerceCart;
use App\Modules\Ecommerce\Models\EcommerceCoupon;
use App\Modules\Ecommerce\Models\EcommerceOrder;
use App\Modules\Ecommerce\Models\ProductReview;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Invoicing\Models\InvoiceLine;
use App\Modules\Products\Models\Product;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EcommerceController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly InventoryService $inventory,
        private readonly AccountingService $accounting,
        private readonly AuditLogService $audit,
    ) {}

    public function overview(): JsonResponse
    {
        $this->ensureEnabled();

        return response()->json([
            'data' => [
                'catalog' => Product::query()->where('is_active', true)->orderBy('name')->get(),
                'coupons' => EcommerceCoupon::query()->orderBy('code')->get(),
                'orders' => EcommerceOrder::query()->with('contact:id,name,email')->orderByDesc('created_at')->get(),
                'reviews' => ProductReview::query()->orderByDesc('created_at')->limit(20)->get(),
                'carts' => EcommerceCart::query()->orderByDesc('last_activity_at')->limit(20)->get(),
            ],
        ]);
    }

    public function saveCart(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'session_key' => ['required', 'string', 'max:120'],
            'customer_email' => ['nullable', 'email'],
            'items' => ['required', 'array'],
        ]);

        $cart = EcommerceCart::query()->updateOrCreate(
            ['session_key' => $data['session_key']],
            [
                'customer_email' => $data['customer_email'] ?? null,
                'items' => $data['items'],
                'last_activity_at' => now(),
            ],
        );

        return response()->json(['data' => $cart]);
    }

    public function storeCoupon(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'alpha_dash'],
            'discount_type' => ['sometimes', 'in:percent,fixed'],
            'discount_percent' => ['required_without:discount_amount', 'numeric', 'gt:0', 'max:90'],
            'discount_amount' => ['nullable', 'numeric', 'gt:0'],
            'expires_at' => ['nullable', 'date'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
        ]);

        $coupon = EcommerceCoupon::query()->create([
            'code' => strtoupper($data['code']),
            'discount_type' => $data['discount_type'] ?? 'percent',
            'discount_percent' => Decimal::normalize((string) ($data['discount_percent'] ?? '0')),
            'discount_amount' => isset($data['discount_amount']) ? Decimal::normalize((string) $data['discount_amount']) : null,
            'expires_at' => $data['expires_at'] ?? null,
            'max_uses' => $data['max_uses'] ?? null,
            'is_active' => true,
        ]);

        return response()->json(['data' => $coupon], 201);
    }

    public function toggleCoupon(string $id): JsonResponse
    {
        $this->ensureEnabled();
        $coupon = EcommerceCoupon::query()->findOrFail($id);
        $coupon->update(['is_active' => ! $coupon->is_active]);

        $this->audit->record('ecommerce.coupon.toggled', 'ecommerce_coupon', $coupon->id, null, [
            'code' => $coupon->code,
            'is_active' => $coupon->is_active,
        ]);

        return response()->json(['data' => $coupon->fresh()]);
    }

    public function checkout(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_email' => ['required', 'email'],
            'coupon_code' => ['nullable', 'string', 'max:32'],
            'shipping_address' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'uuid'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
        ]);

        $company = $this->context->company();
        $warehouse = $this->inventory->ensureDefaultWarehouse($company);

        $coupon = null;
        if (! empty($data['coupon_code'])) {
            $coupon = EcommerceCoupon::query()
                ->where('code', strtoupper($data['coupon_code']))
                ->where('is_active', true)
                ->first();
            if (! $coupon) {
                throw new DomainException('Invalid or inactive coupon code.', 'INVALID_COUPON', 422);
            }
            if ($coupon->expires_at && $coupon->expires_at->isPast()) {
                throw new DomainException('Coupon code has expired.', 'COUPON_EXPIRED', 422);
            }
            if ($coupon->max_uses !== null && $coupon->usage_count >= $coupon->max_uses) {
                throw new DomainException('Coupon usage limit reached.', 'COUPON_LIMIT_REACHED', 422);
            }
        }

        $ecomOrder = DB::transaction(function () use ($data, $company, $warehouse, $coupon, $request) {
            $contact = Contact::query()->firstOrCreate(
                ['company_id' => $company->id, 'email' => mb_strtolower($data['customer_email'])],
                [
                    'tenant_id' => $company->tenant_id,
                    'type' => 'individual',
                    'is_customer' => true,
                    'name' => $data['customer_name'],
                    'currency_code' => $company->currency_code,
                ],
            );

            $subtotal = '0.000000';
            $discountTotal = '0.000000';
            $taxTotal = '0.000000';
            $lines = [];

            $soSeq = SalesOrder::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;
            $soNum = sprintf('SO-WEB-%05d', $soSeq);

            $remainingFixed = $coupon && $coupon->discount_type === 'fixed' && $coupon->discount_amount !== null
                ? (string) $coupon->discount_amount
                : '0.000000';

            foreach ($data['items'] as $item) {
                $product = Product::query()->findOrFail($item['product_id']);
                $qty = Decimal::normalize((string) $item['quantity']);
                $gross = Decimal::mul($qty, $product->sale_price);
                $disc = '0.00';
                if ($coupon) {
                    if ($coupon->discount_type === 'fixed' && Decimal::comp($remainingFixed, '0') > 0) {
                        $applied = Decimal::comp($remainingFixed, $gross) >= 0 ? $gross : $remainingFixed;
                        $disc = Decimal::round($applied, 2);
                        $remainingFixed = Decimal::sub($remainingFixed, $applied);
                    } else {
                        $disc = Decimal::round(Decimal::div(Decimal::mul($gross, $coupon->discount_percent), '100'), 2);
                    }
                }
                $lineSub = Decimal::round(Decimal::sub($gross, $disc), 2);
                $lineTax = Decimal::round(Decimal::div(Decimal::mul($lineSub, $product->tax_rate_percent), '100'), 2);
                $lineTotal = Decimal::add($lineSub, $lineTax);

                $subtotal = Decimal::add($subtotal, $gross);
                $discountTotal = Decimal::add($discountTotal, $disc);
                $taxTotal = Decimal::add($taxTotal, $lineTax);

                if ($product->product_type === 'storable') {
                    $this->inventory->recordMove(
                        product: $product,
                        warehouse: $warehouse,
                        moveType: 'delivery',
                        quantityDelta: Decimal::mul($qty, '-1'),
                        reference: $soNum,
                        unitCost: $product->cost_price,
                        sourceType: 'ecommerce_order',
                        actor: $request->user(),
                    );
                }

                $lines[] = [
                    'product_id' => $product->id,
                    'description' => $product->name,
                    'quantity' => $qty,
                    'unit_price' => $product->sale_price,
                    'discount_percent' => $coupon?->discount_percent ?? '0.000000',
                    'tax_rate_percent' => $product->tax_rate_percent,
                    'line_subtotal' => Decimal::normalize($lineSub),
                    'line_tax' => Decimal::normalize($lineTax),
                    'line_total' => $lineTotal,
                ];
            }

            $netSubtotal = Decimal::sub($subtotal, $discountTotal);
            $grand = Decimal::add($netSubtotal, $taxTotal);

            $so = SalesOrder::query()->create([
                'order_number' => $soNum,
                'contact_id' => $contact->id,
                'warehouse_id' => $warehouse->id,
                'status' => 'invoiced',
                'order_date' => now()->toDateString(),
                'currency_code' => $company->currency_code,
                'subtotal' => $netSubtotal,
                'tax_total' => $taxTotal,
                'grand_total' => $grand,
                'created_by' => $request->user()->id,
                'confirmed_at' => now(),
            ]);
            foreach ($lines as $l) {
                SalesOrderLine::query()->create(['sales_order_id' => $so->id, 'delivered_quantity' => $l['quantity'], 'invoiced_quantity' => $l['quantity'], ...$l]);
            }

            $invSeq = Invoice::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;
            $inv = Invoice::query()->create([
                'invoice_number' => sprintf('INV-WEB-%05d', $invSeq),
                'invoice_type' => 'customer_invoice',
                'contact_id' => $contact->id,
                'sales_order_id' => $so->id,
                'status' => 'draft',
                'issue_date' => now()->toDateString(),
                'due_date' => now()->toDateString(),
                'currency_code' => $company->currency_code,
                'subtotal' => $netSubtotal,
                'tax_total' => $taxTotal,
                'grand_total' => $grand,
                'amount_paid' => '0.000000',
                'amount_due' => $grand,
            ]);
            foreach ($lines as $l) {
                InvoiceLine::query()->create([
                    'invoice_id' => $inv->id,
                    'product_id' => $l['product_id'],
                    'description' => $l['description'],
                    'quantity' => $l['quantity'],
                    'unit_price' => $l['unit_price'],
                    'tax_rate_percent' => $l['tax_rate_percent'],
                    'line_subtotal' => $l['line_subtotal'],
                    'line_tax' => $l['line_tax'],
                    'line_total' => $l['line_total'],
                ]);
            }

            $je = $this->accounting->postInvoiceJournal($inv, $company, $request->user());
            $inv->update(['status' => 'posted', 'journal_entry_id' => $je->id, 'posted_by' => $request->user()->id, 'posted_at' => now()]);
            $this->accounting->registerPayment($company, $inv->fresh(), $grand, now()->toDateString(), 'gateway', $soNum, $request->user());

            if ($coupon) {
                $coupon->increment('usage_count');
            }

            $ecomSeq = EcommerceOrder::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;
            $ecomOrder = EcommerceOrder::query()->create([
                'order_number' => sprintf('WEB-%s-%05d', now()->format('Y'), $ecomSeq),
                'contact_id' => $contact->id,
                'sales_order_id' => $so->id,
                'invoice_id' => $inv->id,
                'coupon_code' => $coupon?->code,
                'shipping_address' => $data['shipping_address'] ?? null,
                'subtotal' => $subtotal,
                'discount_amount' => $discountTotal,
                'tax_total' => $taxTotal,
                'grand_total' => $grand,
                'status' => 'paid',
            ]);

            $this->audit->record('ecommerce.order.paid', 'ecommerce_order', $ecomOrder->id, null, ['order_number' => $ecomOrder->order_number, 'grand_total' => $grand]);

            return $ecomOrder;
        });

        return response()->json(['data' => $ecomOrder->load('contact')], 201);
    }

    public function updateOrderStatus(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'status' => ['required', 'in:paid,packed,shipped,delivered,cancelled'],
            'shipping_carrier' => ['nullable', 'string', 'max:64'],
            'tracking_number' => ['nullable', 'string', 'max:120'],
        ]);

        $order = EcommerceOrder::query()->findOrFail($id);
        $previous = $order->status;
        $order->update($data);

        $this->audit->record('ecommerce.order.status_updated', 'ecommerce_order', $order->id, ['status' => $previous], [
            'order_number' => $order->order_number,
            'status' => $order->status,
        ]);

        return response()->json(['data' => $order->fresh()->load('contact')]);
    }

    public function exportOrdersCsv(): StreamedResponse
    {
        $this->ensureEnabled();
        $orders = EcommerceOrder::query()->with('contact:id,name,email')->orderByDesc('created_at')->get();

        $rows = $orders->map(fn (EcommerceOrder $o) => [
            $o->order_number,
            $o->contact?->name ?? '',
            $o->contact?->email ?? '',
            $o->coupon_code ?? '',
            $o->status,
            Decimal::round((string) $o->subtotal, 2),
            Decimal::round((string) $o->discount_amount, 2),
            Decimal::round((string) $o->tax_total, 2),
            Decimal::round((string) $o->grand_total, 2),
            $o->created_at?->toIso8601String() ?? '',
        ])->all();

        $this->audit->record('ecommerce.orders.exported', 'ecommerce_order', null, null, [
            'row_count' => count($rows),
        ]);

        return CsvExport::streamDownload(
            'ecommerce-orders-'.now()->format('Y-m-d').'.csv',
            ['Order #', 'Customer', 'Email', 'Coupon Code', 'Status', 'Subtotal', 'Discount', 'Tax Total', 'Grand Total', 'Created At'],
            $rows,
        );
    }

    public function storeReview(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'product_id' => ['required', 'uuid'],
            'author_name' => ['required', 'string', 'max:120'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['required', 'string', 'max:1000'],
        ]);

        Product::query()->findOrFail($data['product_id']);
        $review = ProductReview::query()->create($data);

        return response()->json(['data' => $review], 201);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'ecommerce')) {
            throw new DomainException('eCommerce module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

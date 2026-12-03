<?php

namespace App\Modules\Sales\Services;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\Models\Company;
use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Invoicing\Services\InvoiceService;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Services\PriceListService;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Modules\Sales\Models\SalesSubscription;
use Illuminate\Support\Facades\DB;

/**
 * Shared quotation creation, line pricing resolution, and subscription billing helper.
 */
final class SalesOrderService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly PriceListService $priceLists,
        private readonly AuditLogService $audit,
        private readonly InvoiceService $invoices,
    ) {}

    /**
     * @param  array<int, array{product_id: string, quantity: string|float|int, unit_price?: string|float|int|null, discount_percent?: string|float|int|null}>  $rawLines
     */
    public function createQuotation(
        Company $company,
        Contact $contact,
        array $rawLines,
        User $actor,
        ?Warehouse $warehouse = null,
        ?string $opportunityId = null,
        ?string $orderDate = null,
        ?string $validUntil = null,
        ?string $notes = null,
    ): SalesOrder {
        $resolvedWarehouse = $warehouse ?? $this->inventory->ensureDefaultWarehouse($company);

        $order = DB::transaction(function () use (
            $company,
            $contact,
            $rawLines,
            $actor,
            $resolvedWarehouse,
            $opportunityId,
            $orderDate,
            $validUntil,
            $notes,
        ) {
            $seq = SalesOrder::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;
            $orderNumber = sprintf('SO-%s-%05d', now()->format('Y'), $seq);

            $calc = $this->computeOrderLines($rawLines, $contact->id);
            $grandTotal = Decimal::add($calc['subtotal'], $calc['tax_total']);

            $order = SalesOrder::query()->create([
                'tenant_id' => $company->tenant_id,
                'company_id' => $company->id,
                'order_number' => $orderNumber,
                'version' => 1,
                'contact_id' => $contact->id,
                'opportunity_id' => $opportunityId,
                'warehouse_id' => $resolvedWarehouse->id,
                'status' => 'draft',
                'order_date' => $orderDate ?? now()->toDateString(),
                'valid_until' => $validUntil ?? now()->addDays(30)->toDateString(),
                'currency_code' => $company->currency_code,
                'subtotal' => $calc['subtotal'],
                'tax_total' => $calc['tax_total'],
                'grand_total' => $grandTotal,
                'notes' => $notes,
                'created_by' => $actor->id,
            ]);

            foreach ($calc['lines'] as $cl) {
                SalesOrderLine::query()->create(['sales_order_id' => $order->id, ...$cl]);
            }

            return $order;
        });

        $this->audit->record(
            event: 'sales.order.created',
            auditableType: 'sales_order',
            auditableId: $order->id,
            newValues: ['order_number' => $order->order_number, 'grand_total' => $order->grand_total],
            tenantId: $company->tenant_id,
            companyId: $company->id,
            actor: $actor,
        );

        return $order->load('contact', 'lines.product');
    }

    /**
     * @param  array<int, array{product_id: string, quantity: string|float|int, unit_price?: string|float|int|null, discount_percent?: string|float|int|null}>  $rawLines
     * @return array{subtotal: string, tax_total: string, lines: array<int, array<string, mixed>>}
     */
    public function computeOrderLines(array $rawLines, string $contactId): array
    {
        $subtotal = '0.000000';
        $taxTotal = '0.000000';
        $computedLines = [];

        foreach ($rawLines as $l) {
            $product = Product::query()->findOrFail($l['product_id']);
            $qty = Decimal::normalize((string) $l['quantity']);
            $resolved = $this->priceLists->resolve($product, $contactId, $qty);
            $price = isset($l['unit_price'])
                ? Decimal::normalize((string) $l['unit_price'])
                : $resolved['unit_price'];
            $discPct = isset($l['discount_percent'])
                ? Decimal::normalize((string) $l['discount_percent'])
                : $resolved['discount_percent'];
            $taxPct = Decimal::normalize($product->tax_rate_percent);

            $gross = Decimal::mul($qty, $price);
            $discountAmt = Decimal::div(Decimal::mul($gross, $discPct), '100');
            $lineSub = Decimal::round(Decimal::sub($gross, $discountAmt), 2);
            $lineTax = Decimal::round(Decimal::div(Decimal::mul($lineSub, $taxPct), '100'), 2);
            $lineTotal = Decimal::add($lineSub, $lineTax);

            $subtotal = Decimal::add($subtotal, $lineSub);
            $taxTotal = Decimal::add($taxTotal, $lineTax);

            $computedLines[] = [
                'product_id' => $product->id,
                'description' => $product->name,
                'quantity' => $qty,
                'unit_price' => $price,
                'discount_percent' => $discPct,
                'tax_rate_percent' => $taxPct,
                'line_subtotal' => Decimal::normalize($lineSub),
                'line_tax' => Decimal::normalize($lineTax),
                'line_total' => $lineTotal,
            ];
        }

        return ['subtotal' => $subtotal, 'tax_total' => $taxTotal, 'lines' => $computedLines];
    }

    /**
     * Bill one billing cycle for an active subscription and advance next_billing_date.
     *
     * @return array{subscription: SalesSubscription, invoice: Invoice}
     */
    public function billSubscription(SalesSubscription $subscription, Company $company, ?User $actor = null): array
    {
        $result = DB::transaction(function () use ($subscription, $company, $actor) {
            /** @var SalesSubscription $sub */
            $sub = SalesSubscription::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($subscription->id);
            if ($sub->status !== 'active') {
                throw new DomainException('Only active subscriptions can be billed.', 'SUBSCRIPTION_NOT_ACTIVE', 422);
            }

            $contact = Contact::query()->withoutGlobalScopes()->findOrFail($sub->contact_id);
            $invoice = $this->invoices->createInvoice(
                company: $company,
                contact: $contact,
                invoiceType: 'customer_invoice',
                lines: [[
                    'description' => "{$sub->plan_name} ({$sub->billing_cycle})",
                    'quantity' => '1.000000',
                    'unit_price' => (string) $sub->recurring_amount,
                    'tax_rate_percent' => (string) $sub->tax_rate_percent,
                ]],
                issueDate: now()->toDateString(),
                dueDate: now()->addDays(14)->toDateString(),
                notes: "Recurring cycle billing for {$sub->subscription_number} ({$sub->plan_name})",
                actor: $actor,
            );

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

            return [
                'subscription' => $sub->fresh()->load('contact:id,name,email'),
                'invoice' => $invoice->load('lines', 'contact'),
            ];
        });

        $this->audit->record(
            event: 'sales.subscription.billed',
            auditableType: 'sales_subscription',
            auditableId: $subscription->id,
            newValues: ['invoice_number' => $result['invoice']->invoice_number],
            tenantId: $company->tenant_id,
            companyId: $company->id,
            actor: $actor,
        );

        return $result;
    }
}

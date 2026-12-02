<?php

namespace App\Modules\Reports\Services;

use App\Core\IAM\Services\PermissionEvaluator;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\Models\Company;
use App\Models\User;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\Hr\Models\Employee;
use App\Modules\Inventory\Models\StockQuant;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Purchase\Models\PurchaseOrder;
use App\Modules\Sales\Models\SalesOrder;

final class ReportBuilderService
{
    private const SOURCE_PERMISSIONS = [
        'invoices' => 'invoicing.invoices.view',
        'sales_orders' => 'sales.orders.view',
        'purchase_orders' => 'purchase.orders.view',
        'employees' => 'hr.employees.view',
        'stock_quants' => 'inventory.stock.view',
        'ar_aging' => 'invoicing.invoices.view',
        'ap_aging' => 'invoicing.invoices.view',
        'inventory_valuation' => 'inventory.stock.view',
    ];

    public function __construct(
        private readonly PermissionEvaluator $permissions,
        private readonly AccountingService $accounting,
    ) {}

    public function runReport(string $dataSource, array $config, User $user, Company $company): array
    {
        $requiredPerm = self::SOURCE_PERMISSIONS[$dataSource] ?? null;
        if (! $requiredPerm) {
            throw new DomainException("Unsupported report data source [{$dataSource}].", 'INVALID_REPORT_SOURCE', 422);
        }

        if (! $this->permissions->can($user, $requiredPerm, $company)) {
            throw new DomainException("You lack permission [{$requiredPerm}] to query {$dataSource}.", 'FORBIDDEN', 403);
        }

        $rows = match ($dataSource) {
            'invoices' => Invoice::query()->where('company_id', $company->id)->get(['invoice_number', 'invoice_type', 'status', 'issue_date', 'grand_total', 'amount_due'])->toArray(),
            'sales_orders' => SalesOrder::query()->where('company_id', $company->id)->get(['order_number', 'status', 'order_date', 'grand_total'])->toArray(),
            'purchase_orders' => PurchaseOrder::query()->where('company_id', $company->id)->get(['po_number', 'status', 'order_date', 'grand_total'])->toArray(),
            'employees' => Employee::query()->where('company_id', $company->id)->get(['employee_code', 'full_name', 'job_title', 'status', 'base_salary'])->toArray(),
            'stock_quants' => StockQuant::query()->with('product:id,sku,name')->where('company_id', $company->id)->get()->map(fn ($q) => [
                'sku' => $q->product?->sku,
                'name' => $q->product?->name,
                'quantity_on_hand' => $q->quantity_on_hand,
                'quantity_reserved' => $q->quantity_reserved,
            ])->toArray(),
            'ar_aging' => $this->accounting->agingSummary($company->id, 'customer_invoice')['rows'],
            'ap_aging' => $this->accounting->agingSummary($company->id, 'supplier_bill')['rows'],
            'inventory_valuation' => StockQuant::query()
                ->with(['product:id,sku,name,cost_price,sale_price', 'warehouse:id,code'])
                ->where('company_id', $company->id)
                ->get()
                ->map(function (StockQuant $q) {
                    $qty = (string) $q->quantity_on_hand;
                    $cost = (string) ($q->product?->cost_price ?? '0');
                    $sale = (string) ($q->product?->sale_price ?? '0');

                    return [
                        'warehouse' => $q->warehouse?->code ?? '—',
                        'sku' => $q->product?->sku ?? '—',
                        'name' => $q->product?->name ?? '—',
                        'quantity_on_hand' => Decimal::round($qty, 2),
                        'unit_cost' => Decimal::round($cost, 2),
                        'stock_value' => Decimal::round(Decimal::mul($qty, $cost), 2),
                        'potential_retail_value' => Decimal::round(Decimal::mul($qty, $sale), 2),
                    ];
                })->toArray(),
        };

        $groupBy = $config['group_by'] ?? null;
        $sumField = $config['sum_field'] ?? null;
        $summary = ['row_count' => count($rows)];

        if ($sumField && count($rows) > 0 && array_key_exists($sumField, $rows[0])) {
            $total = '0.000000';
            foreach ($rows as $r) {
                $total = Decimal::add($total, (string) ($r[$sumField] ?? '0'));
            }
            $summary["total_{$sumField}"] = $total;
        }

        if ($groupBy && count($rows) > 0 && array_key_exists($groupBy, $rows[0])) {
            $groups = [];
            foreach ($rows as $r) {
                $k = (string) ($r[$groupBy] ?? 'unknown');
                $groups[$k] = ($groups[$k] ?? 0) + 1;
            }
            $summary['grouped_counts'] = $groups;
        }

        return [
            'data_source' => $dataSource,
            'summary' => $summary,
            'rows' => $rows,
        ];
    }
}

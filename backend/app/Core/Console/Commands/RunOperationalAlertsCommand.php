<?php

namespace App\Core\Console\Commands;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Notifications\Services\NotificationService;
use App\Core\Tenancy\Models\Company;
use App\Models\User;
use App\Modules\Helpdesk\Models\HelpdeskTicket;
use App\Modules\Hr\Models\Employee;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Invoicing\Models\Invoice;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Scheduled automation runner scanning overdue invoices, low-stock reorder alerts,
 * expiring HR contracts, and helpdesk SLA breaches across active companies.
 */
class RunOperationalAlertsCommand extends Command
{
    protected $signature = 'funaos:run-alerts';

    protected $description = 'Dispatch deduplicated ERP alerts for overdue invoices, low stock, expiring HR contracts, and SLA breaches.';

    public function handle(
        NotificationService $notifications,
        InventoryService $inventory,
        AuditLogService $audit,
    ): int {
        $today = now()->toDateString();
        $counts = [
            'overdue_invoices' => 0,
            'low_stock' => 0,
            'expiring_contracts' => 0,
            'sla_breaches' => 0,
        ];

        $companies = Company::query()->withoutGlobalScopes()->where('is_active', true)->get();

        foreach ($companies as $company) {
            $recipient = User::query()
                ->where('tenant_id', $company->tenant_id)
                ->where('status', 'active')
                ->orderBy('created_at')
                ->first();

            if (! $recipient) {
                continue;
            }

            $overdueCount = Invoice::query()
                ->withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->whereIn('status', ['posted', 'partial'])
                ->whereDate('due_date', '<', $today)
                ->count();

            if ($overdueCount > 0 && Cache::add("alert:overdue:{$company->id}:{$today}", true, now()->addHours(23))) {
                $notifications->send(
                    recipient: $recipient,
                    title: "{$overdueCount} Overdue Invoice(s) in {$company->code}",
                    body: 'Posted customer/supplier invoices have passed their due date.',
                    type: 'finance_alert',
                    severity: 'warning',
                    actionUrl: '/invoicing',
                    companyId: $company->id,
                );
                $counts['overdue_invoices'] += $overdueCount;
            }

            $lowStock = $inventory->reorderProposals($company->id);
            if (count($lowStock) > 0 && Cache::add("alert:low_stock:{$company->id}:{$today}", true, now()->addHours(23))) {
                $notifications->send(
                    recipient: $recipient,
                    title: count($lowStock) . " Low-Stock Reorder Alert(s) in {$company->code}",
                    body: 'Inventory levels fell below configured reorder thresholds.',
                    type: 'inventory_alert',
                    severity: 'warning',
                    actionUrl: '/inventory',
                    companyId: $company->id,
                );
                $counts['low_stock'] += count($lowStock);
            }

            $expiring = Employee::query()
                ->withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('status', 'active')
                ->whereNotNull('contract_end_date')
                ->whereDate('contract_end_date', '<=', now()->addDays(30)->toDateString())
                ->count();

            if ($expiring > 0 && Cache::add("alert:contracts:{$company->id}:{$today}", true, now()->addHours(23))) {
                $notifications->send(
                    recipient: $recipient,
                    title: "{$expiring} Employee Contract(s) Expiring Within 30 Days",
                    body: 'Review upcoming contract renewals in HR.',
                    type: 'hr_alert',
                    severity: 'info',
                    actionUrl: '/hr',
                    companyId: $company->id,
                );
                $counts['expiring_contracts'] += $expiring;
            }

            $slaBreached = HelpdeskTicket::query()
                ->withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->whereNotIn('stage', ['resolved', 'closed'])
                ->whereNotNull('sla_due_at')
                ->where('sla_due_at', '<', now())
                ->count();

            if ($slaBreached > 0 && Cache::add("alert:sla:{$company->id}:{$today}", true, now()->addHours(23))) {
                $notifications->send(
                    recipient: $recipient,
                    title: "{$slaBreached} Helpdesk SLA Breach(es) in {$company->code}",
                    body: 'Open support tickets have exceeded their SLA target time.',
                    type: 'helpdesk_alert',
                    severity: 'warning',
                    actionUrl: '/helpdesk',
                    companyId: $company->id,
                );
                $counts['sla_breaches'] += $slaBreached;
            }
        }

        if (array_sum($counts) > 0) {
            $audit->record('system.alerts.dispatched', 'scheduler', null, null, $counts);
        }

        $this->info('Operational alerts summary: ' . json_encode($counts));

        return self::SUCCESS;
    }
}

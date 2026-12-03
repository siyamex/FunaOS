<?php

namespace App\Core\Console\Commands;

use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Tenant;
use App\Models\User;
use App\Modules\Invoicing\Services\InvoiceService;
use App\Modules\Sales\Models\SalesSubscription;
use App\Modules\Sales\Services\SalesOrderService;
use Illuminate\Console\Command;

/**
 * Automates daily subscription cycle billing and overdue AR invoice dunning across active companies.
 */
final class RunBillingAndDunningCommand extends Command
{
    protected $signature = 'funaos:run-billing {--skip-dunning : Only process due subscriptions}';

    protected $description = 'Bill due active sales subscriptions and dispatch overdue AR dunning reminders';

    public function handle(
        SalesOrderService $salesOrders,
        InvoiceService $invoices,
        ModuleRegistry $modules,
        CompanyContext $context,
    ): int {
        $today = now()->toDateString();
        $companies = Company::query()->withoutGlobalScopes()->where('is_active', true)->get();

        $billedCount = 0;
        $dunningCount = 0;

        foreach ($companies as $company) {
            $tenant = Tenant::query()->find($company->tenant_id);
            $actor = User::query()
                ->where('tenant_id', $company->tenant_id)
                ->where('status', 'active')
                ->orderBy('created_at')
                ->first();

            if (! $actor) {
                continue;
            }

            $context->set($tenant, $company, $actor);

            try {
                if ($modules->isEnabledForTenant($company->tenant_id, 'sales')) {
                    $dueSubs = SalesSubscription::query()
                        ->withoutGlobalScopes()
                        ->where('company_id', $company->id)
                        ->where('status', 'active')
                        ->whereDate('next_billing_date', '<=', $today)
                        ->orderBy('next_billing_date')
                        ->get();

                    foreach ($dueSubs as $sub) {
                        $salesOrders->billSubscription($sub, $company, $actor);
                        $billedCount++;
                    }
                }

                if (! $this->option('skip-dunning') && $modules->isEnabledForTenant($company->tenant_id, 'invoicing')) {
                    $dunning = $invoices->runOverdueDunning($company, $actor);
                    $dunningCount += $dunning['reminded_count'];
                }
            } finally {
                $context->clear();
            }
        }

        $this->info("Billing & dunning sweep completed ({$billedCount} billed, {$dunningCount} reminded).");

        return self::SUCCESS;
    }
}

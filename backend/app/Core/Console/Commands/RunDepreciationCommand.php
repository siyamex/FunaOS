<?php

namespace App\Core\Console\Commands;

use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Tenant;
use App\Models\User;
use App\Modules\Accounting\Services\AccountingService;
use Illuminate\Console\Command;

/**
 * Automates monthly fixed-asset depreciation posting across active companies.
 */
final class RunDepreciationCommand extends Command
{
    protected $signature = 'funaos:run-depreciation {--date= : Entry date (YYYY-MM-DD), defaults to today}';

    protected $description = 'Post monthly fixed-asset depreciation entries for all active companies';

    public function handle(
        AccountingService $accounting,
        ModuleRegistry $modules,
        CompanyContext $context,
    ): int {
        $entryDate = (string) ($this->option('date') ?: now()->toDateString());
        $companies = Company::query()->withoutGlobalScopes()->where('is_active', true)->get();

        $postedCount = 0;
        $skippedCount = 0;

        foreach ($companies as $company) {
            if (! $modules->isEnabledForTenant($company->tenant_id, 'accounting')) {
                continue;
            }

            $tenant = Tenant::query()->find($company->tenant_id);
            $actor = User::query()
                ->where('tenant_id', $company->tenant_id)
                ->where('status', 'active')
                ->orderBy('created_at')
                ->first();

            $context->set($tenant, $company, $actor);

            try {
                $summary = $accounting->depreciateAllActiveAssets($company, $entryDate, $actor);
                $postedCount += $summary['depreciated_count'];
                $skippedCount += $summary['skipped_count'];
            } finally {
                $context->clear();
            }
        }

        $this->info("Fixed-asset depreciation sweep completed ({$postedCount} posted, {$skippedCount} skipped).");

        return self::SUCCESS;
    }
}

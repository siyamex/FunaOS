<?php

namespace App\Core\Console\Commands;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Tenant;
use App\Models\User;
use App\Modules\Accounting\Models\RecurringJournal;
use App\Modules\Accounting\Services\AccountingService;
use Illuminate\Console\Command;

/**
 * Executes due active recurring journal templates across active tenant companies.
 */
final class RunRecurringJournalsCommand extends Command
{
    protected $signature = 'funaos:run-recurring';

    protected $description = 'Post due recurring journal templates for all active companies';

    public function handle(
        AccountingService $accounting,
        AuditLogService $audit,
        CompanyContext $context,
    ): int {
        $today = now()->toDateString();

        $dueTemplates = RecurringJournal::query()
            ->withoutGlobalScopes()
            ->where('is_active', true)
            ->whereDate('next_run_date', '<=', $today)
            ->orderBy('next_run_date')
            ->get();

        $postedCount = 0;

        foreach ($dueTemplates as $template) {
            $company = Company::query()
                ->withoutGlobalScopes()
                ->where('is_active', true)
                ->find($template->company_id);

            if (! $company) {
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
                $entry = $accounting->runRecurringJournal($template, $company, $actor);
                $audit->record(
                    event: 'accounting.recurring.scheduled_run',
                    auditableType: 'recurring_journal',
                    auditableId: $template->id,
                    newValues: [
                        'journal_entry_id' => $entry->id,
                        'entry_number' => $entry->entry_number,
                        'next_run_date' => $template->fresh()?->next_run_date?->toDateString(),
                    ],
                    tenantId: $company->tenant_id,
                    companyId: $company->id,
                    actor: $actor,
                );
                $postedCount++;
            } finally {
                $context->clear();
            }
        }

        $this->info("Recurring journal sweep completed ({$postedCount} posted).");

        return self::SUCCESS;
    }
}

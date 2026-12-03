<?php

namespace App\Modules\Payroll\Services;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Models\TenantModule;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\Models\Company;
use App\Models\User;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\Hr\Models\Attendance;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\LeaveRequest;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Models\Payslip;
use Illuminate\Support\Facades\DB;

/**
 * Deterministic, testable, auditable BCmath payroll calculation engine.
 * AI never modifies or determines salary calculations.
 */
final class PayrollCalculatorService
{
    public function __construct(
        private readonly AccountingService $accounting,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @param  array<string, string|float|int>  $allowancesMap  Keyed by employee UUID or '*' for flat allowance
     */
    public function generateRun(
        Company $company,
        string $periodStart,
        string $periodEnd,
        ?User $actor = null,
        array $allowancesMap = [],
    ): PayrollRun {
        $employees = Employee::query()
            ->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->whereIn('status', ['active', 'on_leave'])
            ->get();

        if ($employees->isEmpty()) {
            throw new DomainException('No active employees found for payroll run.', 'NO_EMPLOYEES', 422);
        }

        $config = TenantModule::query()
            ->where('tenant_id', $company->tenant_id)
            ->where('module_slug', 'payroll')
            ->value('config') ?? [];

        $taxPct = Decimal::normalize((string) ($config['income_tax_percent'] ?? '10'));
        $pensionPct = Decimal::normalize((string) ($config['pension_percent'] ?? '7'));
        $otMult = Decimal::normalize((string) ($config['overtime_multiplier'] ?? '1.5'));

        return DB::transaction(function () use ($company, $employees, $periodStart, $periodEnd, $taxPct, $pensionPct, $otMult, $actor, $allowancesMap) {
            $seq = PayrollRun::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;
            $runNumber = sprintf('PR-%s-%04d', date('Y', strtotime($periodEnd)), $seq);

            $run = PayrollRun::query()->create([
                'tenant_id' => $company->tenant_id,
                'company_id' => $company->id,
                'run_number' => $runNumber,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'status' => 'draft',
            ]);

            $totalGross = '0.000000';
            $totalDed = '0.000000';
            $totalNet = '0.000000';

            foreach ($employees as $emp) {
                $otHours = Attendance::query()
                    ->withoutGlobalScopes()
                    ->where('employee_id', $emp->id)
                    ->whereDate('work_date', '>=', $periodStart)
                    ->whereDate('work_date', '<=', $periodEnd)
                    ->get()
                    ->reduce(fn (string $c, Attendance $a) => Decimal::add($c, (string) $a->overtime_hours), '0.000000');

                $unpaidDays = LeaveRequest::query()
                    ->withoutGlobalScopes()
                    ->where('employee_id', $emp->id)
                    ->where('leave_type', 'unpaid')
                    ->where('status', 'approved')
                    ->whereDate('start_date', '<=', $periodEnd)
                    ->whereDate('end_date', '>=', $periodStart)
                    ->get()
                    ->reduce(fn (string $c, LeaveRequest $l) => Decimal::add($c, (string) $l->days_requested), '0.000000');

                $base = Decimal::normalize($emp->base_salary);
                $hourlyRate = Decimal::div($base, '160');
                $dailyRate = Decimal::div($base, '22');
                $unpaidDeduction = Decimal::comp($unpaidDays, '0') > 0
                    ? Decimal::normalize(Decimal::round(Decimal::mul($unpaidDays, $dailyRate), 2))
                    : '0.000000';
                $overtimePay = Decimal::normalize(Decimal::round(Decimal::mul(Decimal::mul($otHours, $hourlyRate), $otMult), 2));
                $rawAllowance = $allowancesMap[$emp->id] ?? ($allowancesMap['*'] ?? '0');
                $allowances = Decimal::normalize((string) $rawAllowance);

                $adjustedBase = Decimal::comp($base, $unpaidDeduction) > 0 ? Decimal::sub($base, $unpaidDeduction) : '0.000000';
                $gross = Decimal::add(Decimal::add($adjustedBase, $overtimePay), $allowances);
                $taxDed = Decimal::normalize(Decimal::round(Decimal::div(Decimal::mul($gross, $taxPct), '100'), 2));
                $pensionDed = Decimal::normalize(Decimal::round(Decimal::div(Decimal::mul($gross, $pensionPct), '100'), 2));
                $net = Decimal::sub($gross, Decimal::add($taxDed, $pensionDed));

                Payslip::query()->create([
                    'payroll_run_id' => $run->id,
                    'employee_id' => $emp->id,
                    'base_salary' => $base,
                    'overtime_pay' => $overtimePay,
                    'allowances' => $allowances,
                    'gross_pay' => $gross,
                    'tax_deduction' => $taxDed,
                    'pension_deduction' => $pensionDed,
                    'net_pay' => $net,
                    'calculation_breakdown' => [
                        'overtime_hours' => $otHours,
                        'overtime_multiplier' => $otMult,
                        'unpaid_leave_days' => $unpaidDays,
                        'unpaid_deduction' => $unpaidDeduction,
                        'tax_percent' => $taxPct,
                        'pension_percent' => $pensionPct,
                    ],
                ]);

                $totalGross = Decimal::add($totalGross, $gross);
                $totalDed = Decimal::add($totalDed, Decimal::add($taxDed, $pensionDed));
                $totalNet = Decimal::add($totalNet, $net);
            }

            $run->update([
                'total_gross' => $totalGross,
                'total_deductions' => $totalDed,
                'total_net' => $totalNet,
            ]);

            $this->audit->record('payroll.run.generated', 'payroll_run', $run->id, null, ['run_number' => $runNumber, 'total_net' => $totalNet], [], $company->tenant_id, $company->id, $actor);

            return $run->fresh()->load('payslips.employee');
        });
    }

    public function approveAndPost(PayrollRun $run, Company $company, ?User $actor = null): PayrollRun
    {
        if ($run->status !== 'draft') {
            throw new DomainException('Only draft payroll runs can be approved and posted.', 'INVALID_PAYROLL_STATE', 422);
        }

        $this->accounting->ensureDefaultCoa($company);

        $expAccount = Account::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', '6000')->firstOrFail();
        $bankAccount = Account::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', '1010')->firstOrFail();
        $taxAccount = Account::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', '2100')->firstOrFail();
        $journal = Journal::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'GEN')->firstOrFail();

        return DB::transaction(function () use ($run, $company, $expAccount, $bankAccount, $taxAccount, $journal, $actor) {
            $lines = [
                [
                    'account_id' => $expAccount->id,
                    'description' => "Payroll Gross Expense — {$run->run_number}",
                    'debit' => $run->total_gross,
                    'credit' => '0',
                ],
                [
                    'account_id' => $bankAccount->id,
                    'description' => "Net Salaries Disbursed — {$run->run_number}",
                    'debit' => '0',
                    'credit' => $run->total_net,
                ],
            ];

            if (Decimal::comp($run->total_deductions, '0') > 0) {
                $lines[] = [
                    'account_id' => $taxAccount->id,
                    'description' => "Payroll Tax & Pension Withheld — {$run->run_number}",
                    'debit' => '0',
                    'credit' => $run->total_deductions,
                ];
            }

            $je = $this->accounting->createAndPostEntry(
                company: $company,
                journal: $journal,
                entryDate: $run->period_end->format('Y-m-d'),
                lines: $lines,
                reference: $run->run_number,
                sourceType: 'payroll_run',
                sourceId: $run->id,
                actor: $actor,
            );

            $run->update([
                'status' => 'posted',
                'journal_entry_id' => $je->id,
                'approved_by' => $actor?->id,
                'approved_at' => now(),
            ]);

            $this->audit->record('payroll.run.posted', 'payroll_run', $run->id, null, ['journal_entry' => $je->entry_number], [], $company->tenant_id, $company->id, $actor);

            return $run->fresh()->load('payslips.employee');
        });
    }
}

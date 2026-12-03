<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Models\Payslip;
use App\Modules\Payroll\Services\PayrollCalculatorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly PayrollCalculatorService $payroll,
        private readonly AuditLogService $audit,
    ) {}

    public function index(): JsonResponse
    {
        $this->ensureEnabled();

        return response()->json([
            'data' => PayrollRun::query()
                ->with('payslips.employee:id,full_name,employee_code')
                ->orderByDesc('created_at')
                ->get(),
        ]);
    }

    public function generate(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'default_allowance' => ['nullable', 'numeric', 'min:0'],
            'allowances' => ['nullable', 'array'],
        ]);

        $allowancesMap = $data['allowances'] ?? [];
        if (isset($data['default_allowance'])) {
            $allowancesMap['*'] = $data['default_allowance'];
        }

        $run = $this->payroll->generateRun(
            company: $this->context->company(),
            periodStart: $data['period_start'],
            periodEnd: $data['period_end'],
            actor: $request->user(),
            allowancesMap: $allowancesMap,
        );

        return response()->json(['data' => $run], 201);
    }

    public function approveAndPost(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $run = PayrollRun::query()->findOrFail($id);

        return response()->json([
            'data' => $this->payroll->approveAndPost($run, $this->context->company(), $request->user()),
        ]);
    }

    public function printable(string $id): JsonResponse
    {
        $this->ensureEnabled();
        $run = PayrollRun::query()->with('payslips.employee')->findOrFail($id);
        $company = $this->context->company();

        $rows = '';
        foreach ($run->payslips as $ps) {
            $emp = e($ps->employee?->full_name ?? '');
            $gross = number_format((float) $ps->gross_pay, 2);
            $net = number_format((float) $ps->net_pay, 2);
            $rows .= "<tr><td>{$emp}</td><td>{$gross}</td><td>{$net}</td></tr>";
        }

        $html = "<!doctype html><html><head><meta charset='utf-8'><title>".e($run->run_number).'</title>'
            .'<style>body{font-family:sans-serif;padding:32px}table{width:100%;border-collapse:collapse}th,td{border-bottom:1px solid #e2e8f0;padding:8px;text-align:left}</style></head><body>'
            .'<h1>'.e($company->name).' — Payslip Batch '.e($run->run_number).'</h1>'
            .'<p>Period: '.e($run->period_start->format('Y-m-d')).' to '.e($run->period_end->format('Y-m-d')).'</p>'
            ."<table><thead><tr><th>Employee</th><th>Gross Pay</th><th>Net Pay</th></tr></thead><tbody>{$rows}</tbody></table>"
            .'</body></html>';

        return response()->json(['data' => ['run_number' => $run->run_number, 'html' => $html]]);
    }

    public function exportBankCsv(string $id): StreamedResponse
    {
        $this->ensureEnabled();
        $run = PayrollRun::query()->with('payslips.employee')->findOrFail($id);
        $company = $this->context->company();

        $headers = [
            'run_number',
            'employee_code',
            'full_name',
            'work_email',
            'base_salary',
            'overtime_pay',
            'tax_deduction',
            'pension_deduction',
            'net_pay',
            'currency_code',
            'run_status',
        ];

        $rows = $run->payslips->map(fn (Payslip $ps) => [
            $run->run_number,
            $ps->employee?->employee_code ?? '',
            $ps->employee?->full_name ?? '',
            $ps->employee?->work_email ?? '',
            $ps->base_salary,
            $ps->overtime_pay,
            $ps->tax_deduction,
            $ps->pension_deduction,
            $ps->net_pay,
            $company->currency_code,
            $run->status,
        ])->all();

        $this->audit->record('payroll.run.exported', 'payroll_run', $run->id, null, [
            'run_number' => $run->run_number,
            'payslip_count' => count($rows),
        ]);

        $filename = 'payroll-'.preg_replace('/[^a-zA-Z0-9_-]/', '_', $run->run_number).'-disbursement.csv';

        return CsvExport::streamDownload($filename, $headers, $rows);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'payroll')) {
            throw new DomainException('Payroll module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

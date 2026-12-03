<?php

namespace App\Modules\Reports\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Reports\Models\SavedReport;
use App\Modules\Reports\Services\ReportBuilderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly ReportBuilderService $reports,
        private readonly AuditLogService $audit,
    ) {}

    public function index(): JsonResponse
    {
        $this->ensureEnabled();

        return response()->json([
            'data' => SavedReport::query()->orderByDesc('created_at')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'data_source' => ['required', 'in:invoices,sales_orders,purchase_orders,employees,stock_quants,ar_aging,ap_aging,inventory_valuation,expenses,crm_leads'],
            'config' => ['nullable', 'array'],
        ]);

        $report = SavedReport::query()->create([
            'company_id' => $this->context->companyId(),
            'name' => $data['name'],
            'data_source' => $data['data_source'],
            'config' => $data['config'] ?? [],
            'created_by' => $request->user()->id,
        ]);

        $this->audit->record('reports.saved', 'saved_report', $report->id, null, [
            'name' => $report->name,
            'data_source' => $report->data_source,
        ]);

        return response()->json(['data' => $report], 201);
    }

    public function run(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'data_source' => ['required', 'string'],
            'config' => ['nullable', 'array'],
        ]);

        return response()->json([
            'data' => $this->reports->runReport(
                dataSource: $data['data_source'],
                config: $data['config'] ?? [],
                user: $request->user(),
                company: $this->context->company(),
            ),
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'data_source' => ['required', 'string'],
            'config' => ['nullable', 'array'],
        ]);

        $report = $this->reports->runReport(
            dataSource: $data['data_source'],
            config: $data['config'] ?? [],
            user: $request->user(),
            company: $this->context->company(),
        );

        $rows = $report['rows'] ?? [];
        $filename = 'funaos-'.preg_replace('/[^a-zA-Z0-9_-]/', '_', $data['data_source']).'.csv';
        $headers = count($rows) > 0 ? array_keys($rows[0]) : [];

        $this->audit->record('reports.exported', 'report', $this->context->companyId(), null, [
            'data_source' => $data['data_source'],
            'row_count' => count($rows),
        ]);

        return CsvExport::streamDownload($filename, $headers, $rows);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'reports')) {
            throw new DomainException('Reports module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

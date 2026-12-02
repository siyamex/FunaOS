<?php

namespace App\Modules\DataImport\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Contacts\Models\Contact;
use App\Modules\DataImport\Models\ImportBatch;
use App\Modules\Products\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DataImportController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly AuditLogService $audit,
    ) {}

    public function index(): JsonResponse
    {
        $this->ensureEnabled();

        return response()->json([
            'data' => ImportBatch::query()->orderByDesc('created_at')->limit(20)->get(),
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'entity_type' => ['required', 'in:contacts,products'],
            'csv_text' => ['nullable', 'string'],
            'rows' => ['nullable', 'array'],
            'field_map' => ['nullable', 'array'],
        ]);

        $rawRows = $data['rows'] ?? $this->parseCsv((string) ($data['csv_text'] ?? ''));
        if ($rawRows === []) {
            throw new DomainException('No rows found to preview.', 'EMPTY_IMPORT', 422);
        }

        $map = $data['field_map'] ?? [];
        $previewRows = [];
        $validCount = 0;
        $dupCount = 0;
        $errCount = 0;
        $seenKeys = [];

        foreach ($rawRows as $index => $raw) {
            $mapped = [];
            foreach ($raw as $k => $v) {
                $targetKey = $map[$k] ?? $k;
                $mapped[$targetKey] = is_string($v) ? trim($v) : $v;
            }

            if ($data['entity_type'] === 'contacts') {
                $email = mb_strtolower((string) ($mapped['email'] ?? ''));
                $name = (string) ($mapped['name'] ?? '');
                $isDup = ($email !== '' && (isset($seenKeys[$email]) || Contact::query()->where('email', $email)->exists()));
                if ($email !== '') {
                    $seenKeys[$email] = true;
                }
                $error = $name === '' ? 'Missing name' : null;
            } else {
                $sku = strtoupper((string) ($mapped['sku'] ?? ''));
                $name = (string) ($mapped['name'] ?? '');
                $isDup = ($sku !== '' && (isset($seenKeys[$sku]) || Product::query()->where('sku', $sku)->exists()));
                if ($sku !== '') {
                    $seenKeys[$sku] = true;
                }
                $error = ($sku === '' || $name === '') ? 'Missing sku or name' : null;
            }

            $status = $error ? 'error' : ($isDup ? 'duplicate' : 'valid');
            if ($status === 'valid') {
                $validCount++;
            } elseif ($status === 'duplicate') {
                $dupCount++;
            } else {
                $errCount++;
            }

            $previewRows[] = [
                'row_number' => $index + 1,
                'status' => $status,
                'error' => $error,
                'data' => $mapped,
            ];
        }

        $batch = ImportBatch::query()->create([
            'entity_type' => $data['entity_type'],
            'status' => 'previewed',
            'total_rows' => count($previewRows),
            'valid_rows' => $validCount,
            'duplicate_rows' => $dupCount,
            'error_rows' => $errCount,
            'preview_payload' => $previewRows,
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $batch], 201);
    }

    public function commit(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $batch = ImportBatch::query()->findOrFail($id);
        if ($batch->status !== 'previewed') {
            throw new DomainException('Import batch must be in previewed state before committing.', 'INVALID_BATCH_STATE', 422);
        }

        $company = $this->context->company();

        $committed = DB::transaction(function () use ($batch, $company) {
            $count = 0;
            foreach ($batch->preview_payload as $row) {
                if (($row['status'] ?? '') !== 'valid') {
                    continue;
                }
                $d = $row['data'];
                if ($batch->entity_type === 'contacts') {
                    Contact::query()->create([
                        'type' => $d['type'] ?? 'company',
                        'is_customer' => filter_var($d['is_customer'] ?? true, FILTER_VALIDATE_BOOLEAN),
                        'is_supplier' => filter_var($d['is_supplier'] ?? false, FILTER_VALIDATE_BOOLEAN),
                        'name' => $d['name'],
                        'email' => ! empty($d['email']) ? mb_strtolower($d['email']) : null,
                        'phone' => $d['phone'] ?? null,
                        'currency_code' => $company->currency_code,
                    ]);
                } else {
                    Product::query()->create([
                        'sku' => strtoupper($d['sku']),
                        'name' => $d['name'],
                        'product_type' => $d['product_type'] ?? 'storable',
                        'sale_price' => Decimal::normalize((string) ($d['sale_price'] ?? '0')),
                        'cost_price' => Decimal::normalize((string) ($d['cost_price'] ?? '0')),
                        'tax_rate_percent' => Decimal::normalize((string) ($d['tax_rate_percent'] ?? '0')),
                    ]);
                }
                $count++;
            }

            $batch->update(['status' => 'committed', 'committed_count' => $count]);

            return $count;
        });

        $this->audit->record('data_import.committed', 'import_batch', $batch->id, null, ['entity_type' => $batch->entity_type, 'committed_count' => $committed]);

        return response()->json(['data' => $batch->fresh()]);
    }

    public function exportBatchCsv(string $id): StreamedResponse
    {
        $this->ensureEnabled();
        $batch = ImportBatch::query()->findOrFail($id);
        $payload = is_array($batch->preview_payload) ? $batch->preview_payload : [];

        $rows = array_map(fn (array $row) => [
            (string) ($row['row_number'] ?? ''),
            $batch->entity_type,
            (string) ($row['status'] ?? ''),
            (string) ($row['error'] ?? ''),
            json_encode($row['data'] ?? [], JSON_UNESCAPED_UNICODE),
        ], $payload);

        $this->audit->record('data_import.batch.exported', 'import_batch', $batch->id, null, [
            'entity_type' => $batch->entity_type,
            'row_count' => count($rows),
        ]);

        return CsvExport::streamDownload(
            "import-batch-{$batch->entity_type}-{$batch->id}.csv",
            ['Row #', 'Entity Type', 'Validation Status', 'Error', 'Row Data JSON'],
            $rows,
        );
    }

    private function parseCsv(string $csv): array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $csv) ?: [])));
        if (count($lines) < 2) {
            return [];
        }

        $headers = str_getcsv(array_shift($lines), ',', '"', '');
        $rows = [];
        foreach ($lines as $line) {
            $vals = str_getcsv($line, ',', '"', '');
            $row = [];
            foreach ($headers as $idx => $h) {
                $row[trim((string) $h)] = $vals[$idx] ?? '';
            }
            $rows[] = $row;
        }

        return $rows;
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'data-import')) {
            throw new DomainException('Data Migration module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

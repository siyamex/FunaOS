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
use App\Modules\Hr\Models\Employee;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Invoicing\Models\InvoiceLine;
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
            'entity_type' => ['required', 'in:contacts,products,employees,invoices'],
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
            } elseif ($data['entity_type'] === 'employees') {
                $empCode = strtoupper((string) ($mapped['employee_code'] ?? ''));
                $email = mb_strtolower((string) ($mapped['work_email'] ?? ($mapped['email'] ?? '')));
                $fullName = (string) ($mapped['full_name'] ?? ($mapped['name'] ?? ''));
                $isDup = ($empCode !== '' && (isset($seenKeys[$empCode]) || Employee::query()->where('employee_code', $empCode)->exists()))
                    || ($email !== '' && (isset($seenKeys[$email]) || Employee::query()->where('work_email', $email)->exists()));
                if ($empCode !== '') {
                    $seenKeys[$empCode] = true;
                }
                if ($email !== '') {
                    $seenKeys[$email] = true;
                }
                $error = ($empCode === '' || $fullName === '' || $email === '') ? 'Missing employee_code, full_name, or work_email' : null;
            } elseif ($data['entity_type'] === 'invoices') {
                $invNum = strtoupper((string) ($mapped['invoice_number'] ?? ''));
                $contactEmail = mb_strtolower((string) ($mapped['contact_email'] ?? ''));
                $contactName = (string) ($mapped['contact_name'] ?? '');
                $hasContact = ($contactEmail !== '' && Contact::query()->where('email', $contactEmail)->exists())
                    || ($contactName !== '' && Contact::query()->where('name', $contactName)->exists());
                $isDup = $invNum !== '' && (isset($seenKeys[$invNum]) || Invoice::query()->where('invoice_number', $invNum)->exists());
                if ($invNum !== '') {
                    $seenKeys[$invNum] = true;
                }
                $amount = $mapped['total'] ?? ($mapped['grand_total'] ?? ($mapped['unit_price'] ?? ''));
                $error = ! $hasContact
                    ? 'Matching customer contact not found (contact_email/contact_name)'
                    : ((! is_numeric($amount) || (float) $amount <= 0) ? 'Missing valid positive total/unit_price' : null);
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
            $createdIds = [];
            foreach ($batch->preview_payload as $row) {
                if (($row['status'] ?? '') !== 'valid') {
                    continue;
                }
                $d = $row['data'];
                if ($batch->entity_type === 'contacts') {
                    $created = Contact::query()->create([
                        'type' => $d['type'] ?? 'company',
                        'is_customer' => filter_var($d['is_customer'] ?? true, FILTER_VALIDATE_BOOLEAN),
                        'is_supplier' => filter_var($d['is_supplier'] ?? false, FILTER_VALIDATE_BOOLEAN),
                        'name' => $d['name'],
                        'email' => ! empty($d['email']) ? mb_strtolower($d['email']) : null,
                        'phone' => $d['phone'] ?? null,
                        'currency_code' => $company->currency_code,
                    ]);
                    $createdIds[] = $created->id;
                } elseif ($batch->entity_type === 'employees') {
                    $created = Employee::query()->create([
                        'employee_code' => strtoupper($d['employee_code']),
                        'full_name' => $d['full_name'] ?? $d['name'],
                        'work_email' => mb_strtolower($d['work_email'] ?? $d['email']),
                        'job_title' => $d['job_title'] ?? 'Staff Member',
                        'hire_date' => ! empty($d['hire_date']) ? $d['hire_date'] : now()->toDateString(),
                        'status' => 'active',
                        'base_salary' => Decimal::normalize((string) ($d['base_salary'] ?? '0')),
                        'currency_code' => $company->currency_code,
                    ]);
                    $createdIds[] = $created->id;
                } elseif ($batch->entity_type === 'invoices') {
                    $contactEmail = mb_strtolower((string) ($d['contact_email'] ?? ''));
                    $contactName = (string) ($d['contact_name'] ?? '');
                    $contact = ($contactEmail !== '' ? Contact::query()->where('email', $contactEmail)->first() : null)
                        ?? ($contactName !== '' ? Contact::query()->where('name', $contactName)->first() : null);
                    if (! $contact) {
                        continue;
                    }
                    $seq = Invoice::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;
                    $invNum = ! empty($d['invoice_number']) ? strtoupper($d['invoice_number']) : sprintf('INV-%s-%05d', now()->format('Y'), $seq);
                    $amount = Decimal::normalize((string) ($d['total'] ?? ($d['grand_total'] ?? ($d['unit_price'] ?? '0'))));
                    $inv = Invoice::query()->create([
                        'contact_id' => $contact->id,
                        'invoice_number' => $invNum,
                        'invoice_type' => 'customer_invoice',
                        'status' => 'draft',
                        'issue_date' => ! empty($d['issue_date']) ? $d['issue_date'] : now()->toDateString(),
                        'due_date' => ! empty($d['due_date']) ? $d['due_date'] : now()->addDays(30)->toDateString(),
                        'currency_code' => $company->currency_code,
                        'subtotal' => $amount,
                        'tax_total' => '0.000000',
                        'grand_total' => $amount,
                        'amount_paid' => '0.000000',
                        'amount_due' => $amount,
                        'notes' => $d['notes'] ?? 'Imported via CSV',
                    ]);
                    InvoiceLine::query()->create([
                        'tenant_id' => $company->tenant_id,
                        'company_id' => $company->id,
                        'invoice_id' => $inv->id,
                        'description' => $d['description'] ?? 'Imported Invoice Line',
                        'quantity' => '1.000000',
                        'unit_price' => $amount,
                        'tax_rate_percent' => '0.000000',
                        'line_subtotal' => $amount,
                        'line_tax' => '0.000000',
                        'line_total' => $amount,
                    ]);
                    $createdIds[] = $inv->id;
                } else {
                    $created = Product::query()->create([
                        'sku' => strtoupper($d['sku']),
                        'name' => $d['name'],
                        'product_type' => $d['product_type'] ?? 'storable',
                        'sale_price' => Decimal::normalize((string) ($d['sale_price'] ?? '0')),
                        'cost_price' => Decimal::normalize((string) ($d['cost_price'] ?? '0')),
                        'tax_rate_percent' => Decimal::normalize((string) ($d['tax_rate_percent'] ?? '0')),
                    ]);
                    $createdIds[] = $created->id;
                }
                $count++;
            }

            $batch->update([
                'status' => 'committed',
                'committed_count' => $count,
                'created_record_ids' => $createdIds,
            ]);

            return $count;
        });

        $this->audit->record('data_import.committed', 'import_batch', $batch->id, null, ['entity_type' => $batch->entity_type, 'committed_count' => $committed]);

        return response()->json(['data' => $batch->fresh()]);
    }

    public function rollback(string $id): JsonResponse
    {
        $this->ensureEnabled();
        $batch = ImportBatch::query()->findOrFail($id);
        if ($batch->status !== 'committed') {
            throw new DomainException('Only committed import batches can be rolled back.', 'INVALID_BATCH_STATE', 422);
        }

        $ids = is_array($batch->created_record_ids) ? $batch->created_record_ids : [];
        if ($ids === []) {
            throw new DomainException('This batch does not have reversible record tracking.', 'NO_ROLLBACK_RECORDS', 422);
        }

        $deletedCount = DB::transaction(function () use ($batch, $ids) {
            $count = match ($batch->entity_type) {
                'contacts' => Contact::query()->whereIn('id', $ids)->forceDelete(),
                'products' => Product::query()->whereIn('id', $ids)->forceDelete(),
                'employees' => Employee::query()->whereIn('id', $ids)->forceDelete(),
                'invoices' => (function () use ($ids) {
                    $draftIds = Invoice::query()->whereIn('id', $ids)->where('status', 'draft')->pluck('id')->all();
                    InvoiceLine::query()->whereIn('invoice_id', $draftIds)->delete();

                    return Invoice::query()->whereIn('id', $draftIds)->forceDelete();
                })(),
                default => 0,
            };
            $batch->update(['status' => 'rolled_back']);

            return $count;
        });

        $this->audit->record('data_import.rolled_back', 'import_batch', $batch->id, null, [
            'entity_type' => $batch->entity_type,
            'deleted_count' => $deletedCount,
        ]);

        return response()->json(['data' => $batch->fresh(), 'deleted_count' => $deletedCount]);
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

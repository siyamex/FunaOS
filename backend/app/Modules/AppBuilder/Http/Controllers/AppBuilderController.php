<?php

namespace App\Modules\AppBuilder\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\AppBuilder\Models\CustomApp;
use App\Modules\AppBuilder\Models\CustomAppRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AppBuilderController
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
            'data' => CustomApp::query()->with('records')->orderBy('name')->get(),
        ]);
    }

    public function storeApp(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'default_view' => ['sometimes', 'in:list,kanban'],
            'fields_schema' => ['required', 'array', 'min:1'],
            'fields_schema.*.name' => ['required', 'string', 'alpha_dash'],
            'fields_schema.*.label' => ['required', 'string'],
            'fields_schema.*.type' => ['required', 'in:text,integer,decimal,boolean,date,selection'],
            'fields_schema.*.required' => ['boolean'],
        ]);

        $slug = Str::slug($data['name']);
        if (CustomApp::query()->where('slug', $slug)->exists()) {
            throw new DomainException("Custom app [{$slug}] already exists.", 'DUPLICATE_APP', 422);
        }

        $app = CustomApp::query()->create([
            'company_id' => $this->context->companyId(),
            'slug' => $slug,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'fields_schema' => $data['fields_schema'],
            'default_view' => $data['default_view'] ?? 'list',
            'version' => 1,
            'environment' => 'published',
            'created_by' => $request->user()->id,
        ]);

        $this->audit->record('app_builder.app.created', 'custom_app', $app->id, null, [
            'slug' => $app->slug,
            'name' => $app->name,
        ]);

        return response()->json(['data' => $app->load('records')], 201);
    }

    public function storeRecord(Request $request, string $appId): JsonResponse
    {
        $this->ensureEnabled();
        $app = CustomApp::query()->findOrFail($appId);
        $payload = $request->validate(['data' => ['required', 'array']])['data'];

        $clean = $this->sanitizeRecordPayload($app, $payload);

        $record = CustomAppRecord::query()->create([
            'custom_app_id' => $app->id,
            'data' => $clean,
            'created_by' => $request->user()->id,
        ]);

        $this->audit->record('app_builder.record.created', 'custom_app_record', $record->id, null, [
            'app_slug' => $app->slug,
        ]);

        return response()->json(['data' => $record], 201);
    }

    public function updateApp(Request $request, string $appId): JsonResponse
    {
        $this->ensureEnabled();
        $app = CustomApp::query()->findOrFail($appId);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'default_view' => ['sometimes', 'in:list,kanban'],
            'fields_schema' => ['sometimes', 'array', 'min:1'],
            'fields_schema.*.name' => ['required_with:fields_schema', 'string', 'alpha_dash'],
            'fields_schema.*.label' => ['required_with:fields_schema', 'string'],
            'fields_schema.*.type' => ['required_with:fields_schema', 'in:text,integer,decimal,boolean,date,selection'],
            'fields_schema.*.required' => ['boolean'],
        ]);

        $app->update([
            ...$data,
            'version' => $app->version + 1,
        ]);

        return response()->json(['data' => $app->fresh()->load('records')]);
    }

    public function updateRecord(Request $request, string $appId, string $recordId): JsonResponse
    {
        $this->ensureEnabled();
        $app = CustomApp::query()->findOrFail($appId);
        $record = CustomAppRecord::query()->where('custom_app_id', $app->id)->findOrFail($recordId);
        $payload = $request->validate(['data' => ['required', 'array']])['data'];

        $clean = $this->sanitizeRecordPayload($app, array_merge($record->data ?? [], $payload));
        $record->update(['data' => $clean]);

        return response()->json(['data' => $record->fresh()]);
    }

    public function destroyRecord(string $appId, string $recordId): JsonResponse
    {
        $this->ensureEnabled();
        $app = CustomApp::query()->findOrFail($appId);
        $record = CustomAppRecord::query()->where('custom_app_id', $app->id)->findOrFail($recordId);
        $record->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    private function sanitizeRecordPayload(CustomApp $app, array $payload): array
    {
        // Schema-driven field validation (no arbitrary code execution)
        $clean = [];
        foreach ($app->fields_schema as $field) {
            $key = $field['name'];
            $label = $field['label'] ?? $key;
            $type = $field['type'] ?? 'text';
            $val = $payload[$key] ?? null;

            if (! empty($field['required']) && ($val === null || $val === '')) {
                throw new DomainException("Field [{$label}] is required.", 'VALIDATION_ERROR', 422);
            }

            if ($val !== null && $val !== '') {
                $val = match ($type) {
                    'integer' => is_numeric($val) ? (int) $val : throw new DomainException("Field [{$label}] must be an integer.", 'VALIDATION_ERROR', 422),
                    'decimal' => is_numeric($val) ? (float) $val : throw new DomainException("Field [{$label}] must be numeric.", 'VALIDATION_ERROR', 422),
                    'boolean' => filter_var($val, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? throw new DomainException("Field [{$label}] must be true or false.", 'VALIDATION_ERROR', 422),
                    'date' => strtotime((string) $val) !== false ? date('Y-m-d', (int) strtotime((string) $val)) : throw new DomainException("Field [{$label}] must be a valid date.", 'VALIDATION_ERROR', 422),
                    default => is_scalar($val) ? (string) $val : $val,
                };
            }

            $clean[$key] = $val;
        }

        return $clean;
    }

    public function exportCsv(string $appId): StreamedResponse
    {
        $this->ensureEnabled();
        $app = CustomApp::query()->with('records')->findOrFail($appId);
        $fields = is_array($app->fields_schema) ? $app->fields_schema : [];

        $headers = array_map(fn (array $f) => (string) ($f['label'] ?? $f['name']), $fields);
        $headers[] = 'Created At';

        $rows = $app->records->map(function (CustomAppRecord $rec) use ($fields) {
            $data = is_array($rec->data) ? $rec->data : [];
            $row = [];
            foreach ($fields as $f) {
                $val = $data[$f['name']] ?? '';
                $row[] = is_bool($val) ? ($val ? 'true' : 'false') : $val;
            }
            $row[] = $rec->created_at?->toIso8601String() ?? '';

            return $row;
        })->all();

        $this->audit->record('app_builder.records.exported', 'custom_app', $app->id, null, [
            'slug' => $app->slug,
            'row_count' => count($rows),
        ]);

        return CsvExport::streamDownload(
            $app->slug.'-records-'.now()->format('Y-m-d').'.csv',
            $headers,
            $rows,
        );
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'app-builder')) {
            throw new DomainException('App Builder module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

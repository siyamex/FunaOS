<?php

namespace App\Modules\Assets\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Assets\Models\EnterpriseAsset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AssetsController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly AuditLogService $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->ensureEnabled();

        $query = EnterpriseAsset::query()->orderBy('asset_tag');
        if ($status = $request->query('condition_status')) {
            $query->where('condition_status', $status);
        }
        if ($category = $request->query('category')) {
            $query->where('category', $category);
        }

        return response()->json([
            'data' => $query->get(),
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $this->ensureEnabled();

        $query = EnterpriseAsset::query()->orderBy('asset_tag');
        if ($status = $request->query('condition_status')) {
            $query->where('condition_status', $status);
        }
        if ($category = $request->query('category')) {
            $query->where('category', $category);
        }

        $rows = $query->get()->map(fn (EnterpriseAsset $asset) => [
            $asset->asset_tag,
            $asset->name,
            $asset->category,
            $asset->location ?? '',
            $asset->condition_status,
            optional($asset->next_maintenance_date)->format('Y-m-d') ?? (string) ($asset->next_maintenance_date ?? ''),
        ])->all();

        $this->audit->record('assets.exported', 'enterprise_asset', $this->context->company()->id, null, [
            'row_count' => count($rows),
            'condition_status' => $request->query('condition_status'),
        ]);

        return CsvExport::streamDownload(
            'enterprise-assets-' . now()->format('Y-m-d') . '.csv',
            ['Asset Tag', 'Name', 'Category', 'Location', 'Condition', 'Next Maintenance Date'],
            $rows,
        );
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'asset_tag' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'in:it_hardware,machinery,facility,medical'],
            'location' => ['nullable', 'string', 'max:255'],
            'next_maintenance_date' => ['nullable', 'date'],
        ]);

        $asset = EnterpriseAsset::query()->create([
            ...$data,
            'asset_tag' => strtoupper($data['asset_tag']),
            'condition_status' => 'operational',
        ]);

        $this->audit->record('assets.registered', 'enterprise_asset', $asset->id, null, [
            'asset_tag' => $asset->asset_tag,
            'category' => $asset->category,
        ]);

        return response()->json(['data' => $asset], 201);
    }

    public function updateStatus(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $asset = EnterpriseAsset::query()->findOrFail($id);
        $data = $request->validate([
            'condition_status' => ['sometimes', 'in:operational,maintenance,retired'],
            'location' => ['nullable', 'string', 'max:255'],
            'next_maintenance_date' => ['nullable', 'date'],
        ]);

        if (empty($data)) {
            throw new DomainException('Provide condition_status, location, or next_maintenance_date to update.', 'EMPTY_ASSET_UPDATE', 422);
        }

        if ($asset->condition_status === 'retired' && ($data['condition_status'] ?? null) === 'maintenance') {
            throw new DomainException('Retired assets cannot transition to maintenance.', 'ASSET_RETIRED', 422);
        }

        $old = $asset->only(array_keys($data));
        $asset->update($data);

        $this->audit->record('assets.updated', 'enterprise_asset', $asset->id, $old, $data);

        return response()->json(['data' => $asset->fresh()]);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'assets')) {
            throw new DomainException('Enterprise Assets module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

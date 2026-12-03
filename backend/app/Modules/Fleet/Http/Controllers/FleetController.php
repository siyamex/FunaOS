<?php

namespace App\Modules\Fleet\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\Fleet\Models\FleetMaintenanceLog;
use App\Modules\Fleet\Models\FleetVehicle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FleetController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly AccountingService $accounting,
        private readonly AuditLogService $audit,
    ) {}

    public function index(): JsonResponse
    {
        $this->ensureEnabled();

        $vehicles = FleetVehicle::query()
            ->with('maintenanceLogs')
            ->orderBy('plate_number')
            ->get()
            ->map(function (FleetVehicle $v) {
                $totalCost = $v->maintenanceLogs->reduce(
                    fn (string $carry, FleetMaintenanceLog $log) => Decimal::add($carry, (string) $log->cost),
                    '0.000000',
                );

                return [
                    ...$v->toArray(),
                    'total_maintenance_cost' => Decimal::round($totalCost, 2),
                ];
            });

        return response()->json([
            'data' => $vehicles,
        ]);
    }

    public function storeVehicle(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'plate_number' => ['required', 'string', 'max:32'],
            'model_name' => ['required', 'string', 'max:120'],
            'odometer_km' => ['nullable', 'integer', 'min:0'],
        ]);

        $vehicle = FleetVehicle::query()->create([
            'plate_number' => strtoupper($data['plate_number']),
            'model_name' => $data['model_name'],
            'odometer_km' => $data['odometer_km'] ?? 0,
            'status' => 'active',
        ]);

        return response()->json(['data' => $vehicle->load('maintenanceLogs')], 201);
    }

    public function updateStatus(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'status' => ['required', 'in:active,maintenance,retired'],
        ]);

        $vehicle = FleetVehicle::query()->findOrFail($id);
        $previous = $vehicle->status;
        $vehicle->update(['status' => $data['status']]);

        $this->audit->record('fleet.vehicle.status_updated', 'fleet_vehicle', $vehicle->id, ['status' => $previous], [
            'plate_number' => $vehicle->plate_number,
            'status' => $vehicle->status,
        ]);

        $fresh = $vehicle->fresh()->load('maintenanceLogs');
        $totalCost = $fresh->maintenanceLogs->reduce(
            fn (string $carry, FleetMaintenanceLog $log) => Decimal::add($carry, (string) $log->cost),
            '0.000000',
        );

        return response()->json([
            'data' => [
                ...$fresh->toArray(),
                'total_maintenance_cost' => Decimal::round($totalCost, 2),
            ],
        ]);
    }

    public function exportCsv(): StreamedResponse
    {
        $this->ensureEnabled();
        $vehicles = FleetVehicle::query()->with('maintenanceLogs')->orderBy('plate_number')->get();

        $rows = $vehicles->map(function (FleetVehicle $v) {
            $totalCost = $v->maintenanceLogs->reduce(
                fn (string $carry, FleetMaintenanceLog $log) => Decimal::add($carry, (string) $log->cost),
                '0.000000',
            );

            return [
                $v->plate_number,
                $v->model_name,
                $v->status,
                (string) $v->odometer_km,
                (string) $v->maintenanceLogs->count(),
                Decimal::round($totalCost, 2),
            ];
        })->all();

        $this->audit->record('fleet.vehicles.exported', 'fleet_vehicle', null, null, [
            'row_count' => count($rows),
        ]);

        return CsvExport::streamDownload(
            'fleet-vehicles-'.now()->format('Y-m-d').'.csv',
            ['Plate Number', 'Model', 'Status', 'Odometer (km)', 'Maintenance Logs', 'Total Maintenance Cost'],
            $rows,
        );
    }

    public function logMaintenance(Request $request, string $vehicleId): JsonResponse
    {
        $this->ensureEnabled();
        $vehicle = FleetVehicle::query()->findOrFail($vehicleId);
        if ($vehicle->status === 'retired') {
            throw new DomainException('Cannot log maintenance on a retired vehicle.', 'VEHICLE_RETIRED', 422);
        }
        $data = $request->validate([
            'service_type' => ['required', 'string', 'max:64'],
            'cost' => ['required', 'numeric', 'min:0'],
            'odometer_km' => ['required', 'integer', 'min:0'],
            'fuel_liters' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
            'post_to_ledger' => ['boolean'],
        ]);

        $costNormalized = Decimal::normalize((string) $data['cost']);
        $company = $this->context->company();

        $result = DB::transaction(function () use ($vehicle, $data, $costNormalized, $company, $request) {
            $log = FleetMaintenanceLog::query()->create([
                'vehicle_id' => $vehicle->id,
                'service_date' => now()->toDateString(),
                'service_type' => $data['service_type'],
                'cost' => $costNormalized,
                'odometer_km' => $data['odometer_km'],
                'fuel_liters' => isset($data['fuel_liters']) ? Decimal::round((string) $data['fuel_liters'], 2) : null,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($data['odometer_km'] > $vehicle->odometer_km) {
                $vehicle->update(['odometer_km' => $data['odometer_km']]);
            }

            $je = null;
            if (! empty($data['post_to_ledger']) && Decimal::comp($costNormalized, '0') > 0) {
                $this->accounting->ensureDefaultCoa($company);
                $expAccount = Account::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', '6000')->firstOrFail();
                $bankAccount = Account::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', '1010')->firstOrFail();
                $journal = Journal::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'BNK')->firstOrFail();

                $je = $this->accounting->createAndPostEntry(
                    company: $company,
                    journal: $journal,
                    entryDate: now()->toDateString(),
                    lines: [
                        ['account_id' => $expAccount->id, 'description' => "Fleet {$vehicle->plate_number}: {$data['service_type']}", 'debit' => $costNormalized, 'credit' => '0'],
                        ['account_id' => $bankAccount->id, 'description' => "Fleet Maintenance Payment {$vehicle->plate_number}", 'debit' => '0', 'credit' => $costNormalized],
                    ],
                    reference: "FLT-{$vehicle->plate_number}",
                    sourceType: 'fleet_maintenance',
                    sourceId: $log->id,
                    actor: $request->user(),
                );

                $this->audit->record('fleet.maintenance.posted', 'fleet_maintenance_log', $log->id, null, [
                    'vehicle_id' => $vehicle->id,
                    'cost' => $costNormalized,
                    'journal_entry' => $je->entry_number,
                ]);
            }

            return ['log' => $log, 'journal_entry' => $je];
        });

        $payload = $result['log']->toArray();
        if ($result['journal_entry']) {
            $payload['journal_entry'] = $result['journal_entry'];
        }

        return response()->json(['data' => $payload], 201);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'fleet')) {
            throw new DomainException('Fleet module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

<?php

namespace App\Modules\Manufacturing\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Inventory\Models\StockQuant;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Manufacturing\Models\BillOfMaterial;
use App\Modules\Manufacturing\Models\BomLine;
use App\Modules\Manufacturing\Models\ManufacturingOrder;
use App\Modules\Manufacturing\Models\WorkCenter;
use App\Modules\Products\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManufacturingController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly InventoryService $inventory,
        private readonly AuditLogService $audit,
    ) {}

    public function overview(): JsonResponse
    {
        $this->ensureEnabled();

        $boms = BillOfMaterial::query()
            ->with(['product:id,sku,name', 'lines.component:id,sku,name,uom,cost_price'])
            ->get()
            ->map(function (BillOfMaterial $bom) {
                $totalCost = '0.000000';
                foreach ($bom->lines as $line) {
                    $compCost = (string) ($line->component?->cost_price ?? '0');
                    $totalCost = Decimal::add($totalCost, Decimal::mul((string) $line->quantity, $compCost));
                }
                $bomQty = Decimal::comp((string) $bom->quantity, '0') > 0 ? (string) $bom->quantity : '1';
                $unitCost = Decimal::round(Decimal::div($totalCost, $bomQty), 2);

                return [
                    ...$bom->toArray(),
                    'total_component_cost' => Decimal::round($totalCost, 2),
                    'unit_bom_cost' => $unitCost,
                ];
            });

        $orders = ManufacturingOrder::query()
            ->with(['product:id,sku,name', 'bom.lines.component:id,sku,name,uom,product_type,cost_price', 'workCenter:id,code,name,cost_per_hour'])
            ->orderByDesc('created_at')
            ->get()
            ->map(function (ManufacturingOrder $mo) {
                $mrp = $mo->status === 'planned' ? $this->computeAvailability($mo) : ['ready' => true, 'shortages_count' => 0];

                return [
                    ...$mo->toArray(),
                    'mrp_ready' => $mrp['ready'],
                    'shortages_count' => $mrp['shortages_count'],
                ];
            });

        return response()->json([
            'data' => [
                'work_centers' => WorkCenter::query()->orderBy('code')->get(),
                'boms' => $boms,
                'orders' => $orders,
            ],
        ]);
    }

    public function storeWorkCenter(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'alpha_dash'],
            'name' => ['required', 'string', 'max:120'],
            'cost_per_hour' => ['nullable', 'numeric', 'min:0'],
        ]);

        $wc = WorkCenter::query()->create([
            'code' => strtoupper($data['code']),
            'name' => $data['name'],
            'cost_per_hour' => Decimal::normalize((string) ($data['cost_per_hour'] ?? '0')),
        ]);

        return response()->json(['data' => $wc], 201);
    }

    public function storeBom(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'product_id' => ['required', 'uuid'],
            'quantity' => ['nullable', 'numeric', 'gt:0'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.component_product_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
        ]);

        $product = Product::query()->findOrFail($data['product_id']);
        $bom = DB::transaction(function () use ($data, $product) {
            $bom = BillOfMaterial::query()->create([
                'code' => strtoupper($data['code']),
                'product_id' => $product->id,
                'quantity' => Decimal::normalize((string) ($data['quantity'] ?? '1')),
            ]);

            foreach ($data['lines'] as $l) {
                $comp = Product::query()->findOrFail($l['component_product_id']);
                BomLine::query()->create([
                    'bom_id' => $bom->id,
                    'component_product_id' => $comp->id,
                    'quantity' => Decimal::normalize((string) $l['quantity']),
                ]);
            }

            return $bom;
        });

        return response()->json(['data' => $bom->load('product', 'lines.component')], 201);
    }

    public function storeOrder(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'bom_id' => ['required', 'uuid'],
            'work_center_id' => ['nullable', 'uuid'],
            'quantity_to_produce' => ['required', 'numeric', 'gt:0'],
        ]);

        $bom = BillOfMaterial::query()->findOrFail($data['bom_id']);
        $company = $this->context->company();
        $warehouse = $this->inventory->ensureDefaultWarehouse($company);
        $seq = ManufacturingOrder::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;

        $mo = ManufacturingOrder::query()->create([
            'mo_number' => sprintf('MO-%s-%05d', now()->format('Y'), $seq),
            'bom_id' => $bom->id,
            'product_id' => $bom->product_id,
            'warehouse_id' => $warehouse->id,
            'work_center_id' => $data['work_center_id'] ?? null,
            'quantity_to_produce' => Decimal::normalize((string) $data['quantity_to_produce']),
            'status' => 'planned',
        ]);

        $this->audit->record('manufacturing.order.created', 'manufacturing_order', $mo->id, null, [
            'mo_number' => $mo->mo_number,
            'quantity_to_produce' => $mo->quantity_to_produce,
        ]);

        return response()->json(['data' => $mo->load('product', 'bom', 'workCenter')], 201);
    }

    public function exportOrdersCsv(): StreamedResponse
    {
        $this->ensureEnabled();

        $orders = ManufacturingOrder::query()
            ->with(['product:id,sku,name', 'bom:id,code'])
            ->orderByDesc('created_at')
            ->get();

        $rows = $orders->map(fn (ManufacturingOrder $mo) => [
            $mo->mo_number,
            $mo->product?->sku ?? '',
            $mo->product?->name ?? '',
            $mo->bom?->code ?? '',
            $mo->status,
            Decimal::round((string) $mo->quantity_to_produce, 2),
            Decimal::round((string) ($mo->quantity_produced ?? '0'), 2),
            $mo->completed_at?->toIso8601String() ?? '',
        ])->all();

        $this->audit->record('manufacturing.orders.exported', 'manufacturing_order', $this->context->company()->id, null, [
            'row_count' => count($rows),
        ]);

        return CsvExport::streamDownload(
            'manufacturing-orders-'.now()->format('Y-m-d').'.csv',
            ['MO #', 'Product SKU', 'Product Name', 'BOM Code', 'Status', 'Qty To Produce', 'Qty Produced', 'Completed At'],
            $rows,
        );
    }

    public function availability(string $id): JsonResponse
    {
        $this->ensureEnabled();
        $mo = ManufacturingOrder::query()
            ->with(['bom.lines.component:id,sku,name,uom,product_type,cost_price', 'product:id,sku,name'])
            ->findOrFail($id);

        return response()->json(['data' => $this->computeAvailability($mo)]);
    }

    /**
     * Evaluate real-time component availability and BCmath shortages for a manufacturing order.
     */
    private function computeAvailability(ManufacturingOrder $mo): array
    {
        $bomQty = Decimal::comp((string) $mo->bom->quantity, '0') > 0 ? (string) $mo->bom->quantity : '1';
        $factor = Decimal::div((string) $mo->quantity_to_produce, $bomQty);

        $components = [];
        $shortagesCount = 0;
        $totalShortageCost = '0.000000';

        foreach ($mo->bom->lines as $line) {
            $component = $line->component;
            $required = Decimal::round(Decimal::mul((string) $line->quantity, $factor), 2);
            $isStorable = ($component?->product_type ?? 'storable') === 'storable';

            if (! $isStorable) {
                $available = $required;
                $shortage = '0.00';
            } else {
                $rawNet = '0.000000';
                $quants = StockQuant::query()
                    ->where('warehouse_id', $mo->warehouse_id)
                    ->where('product_id', $line->component_product_id)
                    ->get(['quantity_on_hand', 'quantity_reserved']);
                foreach ($quants as $q) {
                    $rawNet = Decimal::add($rawNet, Decimal::sub((string) $q->quantity_on_hand, (string) $q->quantity_reserved));
                }
                $available = Decimal::comp($rawNet, '0') > 0 ? Decimal::round($rawNet, 2) : '0.00';
                $shortage = Decimal::comp($required, $available) > 0
                    ? Decimal::round(Decimal::sub($required, $available), 2)
                    : '0.00';
            }

            if (Decimal::comp($shortage, '0') > 0) {
                $shortagesCount++;
                $totalShortageCost = Decimal::add(
                    $totalShortageCost,
                    Decimal::mul($shortage, (string) ($component?->cost_price ?? '0')),
                );
            }

            $components[] = [
                'product_id' => $line->component_product_id,
                'sku' => $component?->sku ?? '',
                'name' => $component?->name ?? '',
                'uom' => $component?->uom ?? 'unit',
                'required_qty' => $required,
                'available_qty' => $available,
                'shortage_qty' => $shortage,
                'sufficient' => Decimal::comp($shortage, '0') === 0,
            ];
        }

        return [
            'mo_id' => $mo->id,
            'mo_number' => $mo->mo_number,
            'warehouse_id' => $mo->warehouse_id,
            'quantity_to_produce' => Decimal::round((string) $mo->quantity_to_produce, 2),
            'ready' => $shortagesCount === 0,
            'shortages_count' => $shortagesCount,
            'total_shortage_cost' => Decimal::round($totalShortageCost, 2),
            'components' => $components,
        ];
    }

    public function produce(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $mo = ManufacturingOrder::query()->with(['bom.lines.component', 'product'])->findOrFail($id);
        if (! in_array($mo->status, ['planned', 'in_progress'], true)) {
            throw new DomainException('Manufacturing order is already completed or cancelled.', 'INVALID_MO_STATE', 422);
        }

        $warehouse = Warehouse::query()->findOrFail($mo->warehouse_id);

        DB::transaction(function () use ($mo, $warehouse, $request) {
            $factor = Decimal::div($mo->quantity_to_produce, $mo->bom->quantity);

            foreach ($mo->bom->lines as $line) {
                $consumeQty = Decimal::mul($line->quantity, $factor);
                if ($line->component->product_type === 'storable') {
                    $this->inventory->recordMove(
                        product: $line->component,
                        warehouse: $warehouse,
                        moveType: 'delivery',
                        quantityDelta: Decimal::mul($consumeQty, '-1'),
                        reference: "CONS-{$mo->mo_number}",
                        unitCost: $line->component->cost_price,
                        sourceType: 'manufacturing_order',
                        sourceId: $mo->id,
                        notes: "Raw material consumed for {$mo->mo_number}",
                        actor: $request->user(),
                    );
                }
            }

            if ($mo->product->product_type === 'storable') {
                $this->inventory->recordMove(
                    product: $mo->product,
                    warehouse: $warehouse,
                    moveType: 'receipt',
                    quantityDelta: $mo->quantity_to_produce,
                    reference: "PROD-{$mo->mo_number}",
                    unitCost: $mo->product->cost_price,
                    sourceType: 'manufacturing_order',
                    sourceId: $mo->id,
                    notes: "Finished goods produced from {$mo->mo_number}",
                    actor: $request->user(),
                );
            }

            $mo->update([
                'status' => 'done',
                'quantity_produced' => $mo->quantity_to_produce,
                'completed_at' => now(),
            ]);

            $this->audit->record('manufacturing.order.completed', 'manufacturing_order', $mo->id, null, [
                'mo_number' => $mo->mo_number,
                'produced' => $mo->quantity_to_produce,
            ]);
        });

        return response()->json(['data' => $mo->fresh()->load('product', 'bom')]);
    }

    public function cancelOrder(string $id): JsonResponse
    {
        $this->ensureEnabled();
        $mo = ManufacturingOrder::query()->findOrFail($id);
        if (! in_array($mo->status, ['planned', 'in_progress'], true)) {
            throw new DomainException('Completed or already cancelled manufacturing orders cannot be cancelled.', 'INVALID_MO_STATE', 422);
        }

        $mo->update(['status' => 'cancelled']);

        $this->audit->record('manufacturing.order.cancelled', 'manufacturing_order', $mo->id, null, [
            'mo_number' => $mo->mo_number,
        ]);

        return response()->json(['data' => $mo->fresh()->load('product', 'bom')]);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'manufacturing')) {
            throw new DomainException('Manufacturing module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

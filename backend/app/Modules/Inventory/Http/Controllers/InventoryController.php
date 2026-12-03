<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Inventory\Models\StockMove;
use App\Modules\Inventory\Models\StockQuant;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Products\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryController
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
        $company = $this->context->company();
        $this->inventory->ensureDefaultWarehouse($company);

        $quants = StockQuant::query()
            ->with(['product:id,sku,name,uom,cost_price', 'warehouse:id,code,name'])
            ->get();

        $totalValue = '0.000000';
        $totalUnits = '0.000000';
        $expiringSoon = 0;
        $threshold = now()->addDays(30);

        foreach ($quants as $q) {
            if (Decimal::comp((string) $q->quantity_on_hand, '0') > 0) {
                $totalUnits = Decimal::add($totalUnits, (string) $q->quantity_on_hand);
                $totalValue = Decimal::add(
                    $totalValue,
                    Decimal::mul((string) $q->quantity_on_hand, (string) ($q->product?->cost_price ?? '0')),
                );
                if ($q->expiry_date && $q->expiry_date->lte($threshold)) {
                    $expiringSoon++;
                }
            }
        }

        return response()->json([
            'data' => [
                'warehouses' => Warehouse::query()->with('locations')->orderBy('name')->get(),
                'quants' => $quants,
                'recent_moves' => StockMove::query()->with(['product:id,sku,name', 'warehouse:id,code'])->orderByDesc('created_at')->limit(40)->get(),
                'reorder_proposals' => $this->inventory->reorderProposals($company->id),
                'valuation' => [
                    'total_value' => Decimal::round($totalValue, 2),
                    'total_units' => Decimal::round($totalUnits, 2),
                    'expiring_soon_count' => $expiringSoon,
                ],
            ],
        ]);
    }

    public function storeWarehouse(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'alpha_dash'],
            'name' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);

        $wh = Warehouse::query()->create([
            'code' => strtoupper($data['code']),
            'name' => $data['name'],
            'address' => $data['address'] ?? null,
            'is_default' => false,
        ]);
        $this->inventory->defaultLocation($wh);

        return response()->json(['data' => $wh->load('locations')], 201);
    }

    public function adjust(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'product_id' => ['required', 'uuid'],
            'warehouse_id' => ['nullable', 'uuid'],
            'quantity_delta' => ['required', 'numeric', 'not_in:0'],
            'lot_serial' => ['nullable', 'string', 'max:64'],
            'expiry_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $product = Product::query()->findOrFail($data['product_id']);
        $warehouse = ! empty($data['warehouse_id'])
            ? Warehouse::query()->findOrFail($data['warehouse_id'])
            : $this->inventory->ensureDefaultWarehouse($this->context->company());

        $move = $this->inventory->recordMove(
            product: $product,
            warehouse: $warehouse,
            moveType: 'adjustment',
            quantityDelta: (string) $data['quantity_delta'],
            reference: 'ADJ-'.now()->format('YmdHis'),
            unitCost: $product->cost_price,
            lotSerial: $data['lot_serial'] ?? '',
            notes: $data['notes'] ?? 'Manual inventory adjustment',
            actor: $request->user(),
            expiryDate: $data['expiry_date'] ?? null,
        );

        return response()->json(['data' => $move], 201);
    }

    public function transfer(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'product_id' => ['required', 'uuid'],
            'from_warehouse_id' => ['required', 'uuid'],
            'to_warehouse_id' => ['required', 'uuid'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'lot_serial' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $product = Product::query()->findOrFail($data['product_id']);
        $from = Warehouse::query()->findOrFail($data['from_warehouse_id']);
        $to = Warehouse::query()->findOrFail($data['to_warehouse_id']);

        $result = $this->inventory->transferBetweenWarehouses(
            product: $product,
            fromWarehouse: $from,
            toWarehouse: $to,
            quantity: (string) $data['quantity'],
            lotSerial: $data['lot_serial'] ?? '',
            notes: $data['notes'] ?? null,
            actor: $request->user(),
        );

        return response()->json(['data' => $result], 201);
    }

    public function cycleCount(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'warehouse_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:255'],
            'counts' => ['required', 'array', 'min:1', 'max:200'],
            'counts.*.product_id' => ['required', 'uuid'],
            'counts.*.counted_qty' => ['required', 'numeric', 'min:0'],
            'counts.*.lot_serial' => ['nullable', 'string', 'max:64'],
        ]);

        $company = $this->context->company();
        $warehouse = ! empty($data['warehouse_id'])
            ? Warehouse::query()->findOrFail($data['warehouse_id'])
            : $this->inventory->ensureDefaultWarehouse($company);

        $summary = $this->inventory->applyCycleCount(
            company: $company,
            warehouse: $warehouse,
            counts: $data['counts'],
            notes: $data['notes'] ?? null,
            actor: $request->user(),
        );

        return response()->json(['data' => $summary], 201);
    }

    public function exportMovesCsv(Request $request): StreamedResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'warehouse_id' => ['nullable', 'uuid'],
            'product_id' => ['nullable', 'uuid'],
            'move_type' => ['nullable', 'string', 'max:32'],
            'lot_serial' => ['nullable', 'string', 'max:64'],
        ]);

        $query = StockMove::query()
            ->with(['product:id,sku,name', 'warehouse:id,code,name'])
            ->orderByDesc('created_at');

        if (! empty($data['warehouse_id'])) {
            $query->where('warehouse_id', $data['warehouse_id']);
        }
        if (! empty($data['product_id'])) {
            $query->where('product_id', $data['product_id']);
        }
        if (! empty($data['move_type'])) {
            $query->where('move_type', $data['move_type']);
        }
        if (! empty($data['lot_serial'])) {
            $query->where('lot_serial', $data['lot_serial']);
        }

        $moves = $query->limit(2000)->get();

        $rows = $moves->map(fn (StockMove $m) => [
            $m->created_at?->toIso8601String() ?? '',
            $m->reference,
            $m->move_type,
            $m->product?->sku ?? '',
            $m->product?->name ?? '',
            $m->warehouse?->code ?? '',
            $m->lot_serial ?? '',
            Decimal::round((string) $m->quantity_delta, 4),
            Decimal::round((string) $m->unit_cost, 4),
            Decimal::round(Decimal::mul((string) $m->quantity_delta, (string) $m->unit_cost), 2),
            $m->notes ?? '',
        ])->all();

        $this->audit->record('inventory.moves.exported', 'stock_move', null, null, [
            'row_count' => count($rows),
            'filters' => array_filter($data),
        ]);

        return CsvExport::streamDownload(
            'stock-ledger-'.now()->format('Y-m-d').'.csv',
            ['Timestamp', 'Reference', 'Move Type', 'Product SKU', 'Product Name', 'Warehouse', 'Lot / Serial', 'Quantity Delta', 'Unit Cost', 'Line Value', 'Notes'],
            $rows,
        );
    }

    public function traceLotSerial(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'lot_serial' => ['required', 'string', 'max:64'],
        ]);
        $lot = trim($data['lot_serial']);

        $quants = StockQuant::query()
            ->with(['product:id,sku,name,uom', 'warehouse:id,code,name'])
            ->where('lot_serial', $lot)
            ->orderByDesc('quantity_on_hand')
            ->get();

        $moves = StockMove::query()
            ->with(['product:id,sku,name', 'warehouse:id,code,name'])
            ->where('lot_serial', $lot)
            ->orderBy('created_at')
            ->get();

        $totalOnHand = '0.000000';
        foreach ($quants as $q) {
            $totalOnHand = Decimal::add($totalOnHand, (string) $q->quantity_on_hand);
        }

        return response()->json([
            'data' => [
                'lot_serial' => $lot,
                'total_on_hand' => Decimal::round($totalOnHand, 2),
                'quants' => $quants,
                'moves' => $moves,
            ],
        ]);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'inventory')) {
            throw new DomainException('Inventory module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

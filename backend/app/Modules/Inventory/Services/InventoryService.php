<?php

namespace App\Modules\Inventory\Services;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Models\StockMove;
use App\Modules\Inventory\Models\StockQuant;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Products\Models\Product;
use Illuminate\Support\Facades\DB;

final class InventoryService
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly AuditLogService $audit,
    ) {}

    public function ensureDefaultWarehouse(Company $company): Warehouse
    {
        $warehouse = Warehouse::query()
            ->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->orderByDesc('is_default')
            ->first();

        if (! $warehouse) {
            $warehouse = Warehouse::query()->create([
                'tenant_id' => $company->tenant_id,
                'company_id' => $company->id,
                'code' => 'WH-MAIN',
                'name' => 'Main Warehouse',
                'is_default' => true,
            ]);
        }

        StockLocation::query()->withoutGlobalScopes()->firstOrCreate(
            ['warehouse_id' => $warehouse->id, 'code' => 'STOCK'],
            [
                'tenant_id' => $company->tenant_id,
                'company_id' => $company->id,
                'name' => 'General Stock',
                'location_type' => 'internal',
            ],
        );

        return $warehouse;
    }

    public function defaultLocation(Warehouse $warehouse): StockLocation
    {
        return StockLocation::query()
            ->withoutGlobalScopes()
            ->where('warehouse_id', $warehouse->id)
            ->where('location_type', 'internal')
            ->firstOrCreate(
                ['warehouse_id' => $warehouse->id, 'code' => 'STOCK'],
                [
                    'tenant_id' => $warehouse->tenant_id,
                    'company_id' => $warehouse->company_id,
                    'name' => 'General Stock',
                    'location_type' => 'internal',
                ],
            );
    }

    public function recordMove(
        Product $product,
        Warehouse $warehouse,
        string $moveType,
        string $quantityDelta,
        string $reference,
        ?StockLocation $location = null,
        string $unitCost = '0',
        string $lotSerial = '',
        ?string $sourceType = null,
        ?string $sourceId = null,
        ?string $notes = null,
        ?User $actor = null,
        bool $allowNegative = false,
        ?string $expiryDate = null,
    ): StockMove {
        $loc = $location ?? $this->defaultLocation($warehouse);
        $delta = Decimal::normalize($quantityDelta);

        return DB::transaction(function () use (
            $product,
            $warehouse,
            $loc,
            $moveType,
            $delta,
            $reference,
            $unitCost,
            $lotSerial,
            $sourceType,
            $sourceId,
            $notes,
            $actor,
            $allowNegative,
            $expiryDate,
        ) {
            $quant = StockQuant::query()
                ->withoutGlobalScopes()
                ->where('location_id', $loc->id)
                ->where('product_id', $product->id)
                ->where('lot_serial', $lotSerial)
                ->lockForUpdate()
                ->first();

            if (! $quant && $lotSerial === '' && Decimal::comp($delta, '0') < 0) {
                $quant = StockQuant::query()
                    ->withoutGlobalScopes()
                    ->where('location_id', $loc->id)
                    ->where('product_id', $product->id)
                    ->where('quantity_on_hand', '>', 0)
                    ->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END, expiry_date ASC')
                    ->lockForUpdate()
                    ->first();
            }

            if (! $quant) {
                $quant = StockQuant::query()->create([
                    'tenant_id' => $product->tenant_id,
                    'company_id' => $product->company_id,
                    'product_id' => $product->id,
                    'warehouse_id' => $warehouse->id,
                    'location_id' => $loc->id,
                    'lot_serial' => $lotSerial,
                    'expiry_date' => $expiryDate,
                    'quantity_on_hand' => '0.000000',
                    'quantity_reserved' => '0.000000',
                ]);
            } elseif ($expiryDate && Decimal::comp($delta, '0') > 0) {
                $quant->update(['expiry_date' => $expiryDate]);
            }

            $newQty = Decimal::add($quant->quantity_on_hand, $delta);
            if (! $allowNegative && Decimal::comp($newQty, '0') < 0) {
                throw new DomainException(
                    "Insufficient stock for [{$product->sku}] in {$warehouse->name}. On hand: {$quant->quantity_on_hand}, requested change: {$delta}",
                    'INSUFFICIENT_STOCK',
                    422,
                );
            }

            $quant->update(['quantity_on_hand' => $newQty]);

            // Release reservation if this is a delivery
            if ($moveType === 'delivery' && Decimal::comp($quant->quantity_reserved, '0') > 0) {
                $absDelta = ltrim($delta, '-');
                $remainingReserved = Decimal::sub($quant->quantity_reserved, $absDelta);
                if (Decimal::comp($remainingReserved, '0') < 0) {
                    $remainingReserved = '0.000000';
                }
                $quant->update(['quantity_reserved' => $remainingReserved]);
            }

            $move = StockMove::query()->create([
                'tenant_id' => $product->tenant_id,
                'company_id' => $product->company_id,
                'reference' => $reference,
                'product_id' => $product->id,
                'warehouse_id' => $warehouse->id,
                'location_id' => $loc->id,
                'move_type' => $moveType,
                'quantity_delta' => $delta,
                'unit_cost' => Decimal::normalize($unitCost),
                'lot_serial' => $lotSerial,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'notes' => $notes,
                'created_by' => $actor?->id,
            ]);

            $this->audit->record(
                event: "inventory.move.{$moveType}",
                auditableType: 'stock_move',
                auditableId: $move->id,
                newValues: ['sku' => $product->sku, 'delta' => $delta, 'new_on_hand' => $newQty],
                tenantId: $product->tenant_id,
                companyId: $product->company_id,
                actor: $actor,
            );

            return $move;
        });
    }

    public function reserve(Product $product, Warehouse $warehouse, string $quantity): void
    {
        if ($product->product_type !== 'storable') {
            return;
        }

        $loc = $this->defaultLocation($warehouse);
        $qty = Decimal::normalize($quantity);

        DB::transaction(function () use ($product, $loc, $qty) {
            $quants = StockQuant::query()
                ->withoutGlobalScopes()
                ->where('location_id', $loc->id)
                ->where('product_id', $product->id)
                ->orderByRaw("CASE WHEN lot_serial = '' THEN 0 ELSE 1 END, CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END, expiry_date ASC")
                ->lockForUpdate()
                ->get();

            if ($quants->isEmpty()) {
                throw new DomainException("No stock available to reserve for {$product->sku}.", 'INSUFFICIENT_STOCK', 422);
            }

            $totalAvailable = '0.000000';
            foreach ($quants as $q) {
                $avail = Decimal::sub($q->quantity_on_hand, $q->quantity_reserved);
                if (Decimal::comp($avail, '0') > 0) {
                    $totalAvailable = Decimal::add($totalAvailable, $avail);
                }
            }

            if (Decimal::comp($totalAvailable, $qty) < 0) {
                throw new DomainException(
                    "Insufficient unreserved stock for {$product->sku}. Available: {$totalAvailable}, needed: {$qty}",
                    'INSUFFICIENT_STOCK',
                    422,
                );
            }

            $remainingToReserve = $qty;
            foreach ($quants as $q) {
                if (Decimal::comp($remainingToReserve, '0') <= 0) {
                    break;
                }
                $avail = Decimal::sub($q->quantity_on_hand, $q->quantity_reserved);
                if (Decimal::comp($avail, '0') <= 0) {
                    continue;
                }
                $take = Decimal::comp($avail, $remainingToReserve) >= 0 ? $remainingToReserve : $avail;
                $q->update([
                    'quantity_reserved' => Decimal::add($q->quantity_reserved, $take),
                ]);
                $remainingToReserve = Decimal::sub($remainingToReserve, $take);
            }
        });
    }

    public function releaseReservation(Product $product, Warehouse $warehouse, string $quantity): void
    {
        if ($product->product_type !== 'storable') {
            return;
        }

        $qty = Decimal::normalize($quantity);
        if (Decimal::comp($qty, '0') <= 0) {
            return;
        }

        $loc = $this->defaultLocation($warehouse);

        DB::transaction(function () use ($product, $loc, $qty) {
            $quants = StockQuant::query()
                ->withoutGlobalScopes()
                ->where('location_id', $loc->id)
                ->where('product_id', $product->id)
                ->where('quantity_reserved', '>', 0)
                ->lockForUpdate()
                ->get();

            $remaining = $qty;
            foreach ($quants as $quant) {
                if (Decimal::comp($remaining, '0') <= 0) {
                    break;
                }
                $release = Decimal::comp($quant->quantity_reserved, $remaining) >= 0 ? $remaining : $quant->quantity_reserved;
                $quant->update([
                    'quantity_reserved' => Decimal::sub($quant->quantity_reserved, $release),
                ]);
                $remaining = Decimal::sub($remaining, $release);
            }
        });
    }

    /**
     * Atomically move stock from one warehouse to another inside a single DB transaction.
     *
     * @return array{outbound: StockMove, inbound: StockMove}
     */
    public function transferBetweenWarehouses(
        Product $product,
        Warehouse $fromWarehouse,
        Warehouse $toWarehouse,
        string $quantity,
        string $lotSerial = '',
        ?string $notes = null,
        ?User $actor = null,
    ): array {
        if ($fromWarehouse->id === $toWarehouse->id) {
            throw new DomainException('Source and destination warehouses must be different.', 'SAME_WAREHOUSE_TRANSFER', 422);
        }

        $qty = Decimal::normalize($quantity);
        if (Decimal::comp($qty, '0') <= 0) {
            throw new DomainException('Transfer quantity must be greater than zero.', 'INVALID_TRANSFER_QTY', 422);
        }

        $reference = 'TRF-'.now()->format('YmdHis');
        $memo = $notes ?: "Transfer {$fromWarehouse->code} -> {$toWarehouse->code}";

        return DB::transaction(function () use ($product, $fromWarehouse, $toWarehouse, $qty, $lotSerial, $reference, $memo, $actor) {
            $outbound = $this->recordMove(
                product: $product,
                warehouse: $fromWarehouse,
                moveType: 'transfer_out',
                quantityDelta: Decimal::mul($qty, '-1'),
                reference: $reference,
                unitCost: $product->cost_price,
                lotSerial: $lotSerial,
                sourceType: 'warehouse_transfer',
                sourceId: $toWarehouse->id,
                notes: $memo,
                actor: $actor,
            );

            $inbound = $this->recordMove(
                product: $product,
                warehouse: $toWarehouse,
                moveType: 'transfer_in',
                quantityDelta: $qty,
                reference: $reference,
                unitCost: $product->cost_price,
                lotSerial: $lotSerial,
                sourceType: 'warehouse_transfer',
                sourceId: $fromWarehouse->id,
                notes: $memo,
                actor: $actor,
            );

            return ['outbound' => $outbound, 'inbound' => $inbound];
        });
    }

    public function reorderProposals(string $companyId): array
    {
        $products = Product::query()
            ->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('product_type', 'storable')
            ->where('is_active', true)
            ->get();

        $proposals = [];
        foreach ($products as $p) {
            if (Decimal::comp($p->reorder_min_qty, '0') <= 0) {
                continue;
            }
            $onHand = StockQuant::query()
                ->withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->where('product_id', $p->id)
                ->get()
                ->reduce(fn (string $carry, StockQuant $q) => Decimal::add($carry, $q->quantity_on_hand), '0.000000');

            if (Decimal::comp($onHand, $p->reorder_min_qty) < 0) {
                $suggested = Decimal::sub($p->reorder_target_qty, $onHand);
                if (Decimal::comp($suggested, '0') > 0) {
                    $proposals[] = [
                        'product_id' => $p->id,
                        'sku' => $p->sku,
                        'name' => $p->name,
                        'on_hand' => $onHand,
                        'reorder_min_qty' => $p->reorder_min_qty,
                        'suggested_order_qty' => $suggested,
                    ];
                }
            }
        }

        return $proposals;
    }

    /**
     * Reconcile counted physical inventory quantities against recorded balances inside one transaction.
     *
     * @param  array<int, array{product_id: string, counted_qty: string|float|int, lot_serial?: ?string}>  $counts
     * @return array{reference: string, counted_items: int, adjusted_items: int, variances: array<int, array<string, mixed>>}
     */
    public function applyCycleCount(
        Company $company,
        Warehouse $warehouse,
        array $counts,
        ?string $notes = null,
        ?User $actor = null,
    ): array {
        $loc = $this->defaultLocation($warehouse);
        $reference = 'CC-'.now()->format('YmdHis');

        return DB::transaction(function () use ($company, $warehouse, $loc, $counts, $notes, $actor, $reference) {
            $variances = [];
            $adjusted = 0;

            foreach ($counts as $item) {
                $product = Product::query()
                    ->withoutGlobalScopes()
                    ->where('company_id', $company->id)
                    ->findOrFail($item['product_id']);

                $lotSerial = trim((string) ($item['lot_serial'] ?? ''));
                $counted = Decimal::normalize((string) $item['counted_qty']);
                if (Decimal::comp($counted, '0') < 0) {
                    throw new DomainException("Counted quantity cannot be negative for {$product->sku}.", 'NEGATIVE_COUNT_QTY', 422);
                }

                $quant = StockQuant::query()
                    ->withoutGlobalScopes()
                    ->where('location_id', $loc->id)
                    ->where('product_id', $product->id)
                    ->where('lot_serial', $lotSerial)
                    ->lockForUpdate()
                    ->first();

                $expected = $quant ? $quant->quantity_on_hand : '0.000000';
                $delta = Decimal::sub($counted, $expected);

                if (Decimal::comp($delta, '0') !== 0) {
                    $this->recordMove(
                        product: $product,
                        warehouse: $warehouse,
                        moveType: 'adjustment',
                        quantityDelta: $delta,
                        reference: $reference,
                        location: $loc,
                        unitCost: $product->cost_price,
                        lotSerial: $lotSerial,
                        sourceType: 'cycle_count',
                        notes: $notes ?: "Physical cycle count ({$expected} -> {$counted})",
                        actor: $actor,
                    );
                    $adjusted++;
                }

                $variances[] = [
                    'product_id' => $product->id,
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'expected_qty' => $expected,
                    'counted_qty' => $counted,
                    'delta' => $delta,
                ];
            }

            $this->audit->record(
                event: 'inventory.cycle_count.applied',
                auditableType: 'warehouse',
                auditableId: $warehouse->id,
                newValues: ['reference' => $reference, 'counted_items' => count($counts), 'adjusted_items' => $adjusted],
                tenantId: $company->tenant_id,
                companyId: $company->id,
                actor: $actor,
            );

            return [
                'reference' => $reference,
                'counted_items' => count($counts),
                'adjusted_items' => $adjusted,
                'variances' => $variances,
            ];
        });
    }
}

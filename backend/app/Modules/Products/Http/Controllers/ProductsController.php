<?php

namespace App\Modules\Products\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Inventory\Models\StockQuant;
use App\Modules\Products\Models\PriceList;
use App\Modules\Products\Models\PriceListItem;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductCategory;
use App\Modules\Products\Services\PriceListService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductsController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly AuditLogService $audit,
        private readonly PriceListService $priceLists,
    ) {}

    public function index(): JsonResponse
    {
        $this->ensureEnabled();

        return response()->json([
            'data' => Product::query()->with('category:id,name,code')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:64'],
            'barcode' => ['nullable', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'product_type' => ['required', 'in:storable,consumable,service'],
            'uom' => ['nullable', 'string', 'max:32'],
            'sale_price' => ['required', 'numeric', 'min:0'],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'tax_rate_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'track_serial_lot' => ['boolean'],
            'reorder_min_qty' => ['nullable', 'numeric', 'min:0'],
            'reorder_target_qty' => ['nullable', 'numeric', 'min:0'],
            'category_id' => ['nullable', 'uuid'],
        ]);

        $sku = strtoupper($data['sku']);
        if (Product::query()->where('sku', $sku)->exists()) {
            throw new DomainException("Product SKU [{$sku}] already exists in this company.", 'DUPLICATE_SKU', 422);
        }

        $product = Product::query()->create([
            ...$data,
            'sku' => $sku,
            'uom' => $data['uom'] ?? 'unit',
            'sale_price' => Decimal::normalize((string) $data['sale_price']),
            'cost_price' => Decimal::normalize((string) $data['cost_price']),
            'tax_rate_percent' => Decimal::normalize((string) ($data['tax_rate_percent'] ?? '0')),
            'reorder_min_qty' => Decimal::normalize((string) ($data['reorder_min_qty'] ?? '0')),
            'reorder_target_qty' => Decimal::normalize((string) ($data['reorder_target_qty'] ?? '0')),
            'is_active' => true,
        ]);

        $this->audit->record('products.created', 'product', $product->id, null, ['sku' => $product->sku, 'name' => $product->name]);

        return response()->json(['data' => $product->load('category:id,name,code')], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $product = Product::query()->findOrFail($id);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'barcode' => ['nullable', 'string', 'max:64'],
            'uom' => ['nullable', 'string', 'max:32'],
            'sale_price' => ['sometimes', 'numeric', 'min:0'],
            'cost_price' => ['sometimes', 'numeric', 'min:0'],
            'tax_rate_percent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'track_serial_lot' => ['sometimes', 'boolean'],
            'reorder_min_qty' => ['sometimes', 'numeric', 'min:0'],
            'reorder_target_qty' => ['sometimes', 'numeric', 'min:0'],
            'category_id' => ['nullable', 'uuid'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        foreach (['sale_price', 'cost_price', 'tax_rate_percent', 'reorder_min_qty', 'reorder_target_qty'] as $decField) {
            if (array_key_exists($decField, $data) && $data[$decField] !== null) {
                $data[$decField] = Decimal::normalize((string) $data[$decField]);
            }
        }

        $old = $product->only(array_keys($data));
        $product->update($data);
        $this->audit->record('products.updated', 'product', $product->id, $old, $data);

        return response()->json(['data' => $product->fresh()->load('category:id,name,code')]);
    }

    public function categories(): JsonResponse
    {
        $this->ensureEnabled();

        return response()->json([
            'data' => ProductCategory::query()->orderBy('name')->get(),
        ]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:32', 'alpha_dash'],
        ]);

        $cat = ProductCategory::query()->create([
            'name' => $data['name'],
            'code' => strtoupper($data['code']),
        ]);

        return response()->json(['data' => $cat], 201);
    }

    public function priceLists(): JsonResponse
    {
        $this->ensureEnabled();

        return response()->json([
            'data' => PriceList::query()->with(['contact:id,name', 'items.product:id,sku,name'])->orderBy('name')->get(),
        ]);
    }

    public function storePriceList(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'contact_id' => ['nullable', 'uuid'],
            'is_default' => ['boolean'],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'uuid'],
            'items.*.min_quantity' => ['nullable', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $company = $this->context->company();

        $priceList = DB::transaction(function () use ($data, $company) {
            if (! empty($data['is_default'])) {
                PriceList::query()->where('is_default', true)->update(['is_default' => false]);
            }

            $list = PriceList::query()->create([
                'name' => $data['name'],
                'currency_code' => $company->currency_code,
                'contact_id' => $data['contact_id'] ?? null,
                'is_default' => (bool) ($data['is_default'] ?? false),
                'is_active' => true,
                'valid_from' => $data['valid_from'] ?? null,
                'valid_to' => $data['valid_to'] ?? null,
            ]);

            foreach ($data['items'] as $item) {
                $product = Product::query()->findOrFail($item['product_id']);
                PriceListItem::query()->create([
                    'price_list_id' => $list->id,
                    'product_id' => $product->id,
                    'min_quantity' => Decimal::normalize((string) ($item['min_quantity'] ?? '1')),
                    'unit_price' => Decimal::normalize((string) $item['unit_price']),
                    'discount_percent' => Decimal::normalize((string) ($item['discount_percent'] ?? '0')),
                ]);
            }

            return $list;
        });

        return response()->json(['data' => $priceList->load(['contact:id,name', 'items.product:id,sku,name'])], 201);
    }

    public function resolvePrice(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'product_id' => ['required', 'uuid'],
            'contact_id' => ['nullable', 'uuid'],
            'quantity' => ['nullable', 'numeric', 'gt:0'],
        ]);

        $product = Product::query()->findOrFail($data['product_id']);

        return response()->json([
            'data' => $this->priceLists->resolve(
                product: $product,
                contactId: $data['contact_id'] ?? null,
                quantity: (string) ($data['quantity'] ?? '1'),
            ),
        ]);
    }

    public function exportCsv(): StreamedResponse
    {
        $this->ensureEnabled();

        $headers = [
            'sku',
            'barcode',
            'name',
            'category',
            'product_type',
            'uom',
            'sale_price',
            'cost_price',
            'margin_percent',
            'tax_rate_percent',
            'reorder_min_qty',
        ];

        $products = Product::query()->with('category:id,name')->orderBy('sku')->get();
        $rows = $products->map(function (Product $p) {
            $marginPct = '0.00';
            if (Decimal::comp((string) $p->sale_price, '0') > 0) {
                $profit = Decimal::sub((string) $p->sale_price, (string) $p->cost_price);
                $marginPct = Decimal::round(Decimal::mul(Decimal::div($profit, (string) $p->sale_price), '100'), 2);
            }

            return [
                $p->sku,
                $p->barcode ?? '',
                $p->name,
                $p->category?->name ?? '',
                $p->product_type,
                $p->uom,
                $p->sale_price,
                $p->cost_price,
                $marginPct,
                $p->tax_rate_percent,
                $p->reorder_min_qty,
            ];
        })->all();

        $this->audit->record('products.catalog.exported', 'product_catalog', $this->context->companyId(), null, [
            'product_count' => count($rows),
        ]);

        return CsvExport::streamDownload('funaos-products.csv', $headers, $rows);
    }

    public function lookup(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64'],
        ]);

        $raw = trim($data['code']);
        $upper = strtoupper($raw);

        $product = Product::query()
            ->with('category:id,name,code')
            ->where(fn ($q) => $q->where('barcode', $raw)->orWhere('sku', $upper))
            ->first();

        if (! $product) {
            throw new DomainException("No product matches SKU or barcode [{$raw}].", 'PRODUCT_NOT_FOUND', 404);
        }

        $quants = StockQuant::query()->where('product_id', $product->id)->get(['quantity_on_hand', 'quantity_reserved']);
        $onHand = $quants->reduce(fn (string $c, StockQuant $q) => Decimal::add($c, (string) $q->quantity_on_hand), '0.000000');
        $reserved = $quants->reduce(fn (string $c, StockQuant $q) => Decimal::add($c, (string) $q->quantity_reserved), '0.000000');

        return response()->json([
            'data' => [
                'product' => $product,
                'stock' => [
                    'on_hand' => Decimal::round($onHand, 2),
                    'reserved' => Decimal::round($reserved, 2),
                    'available' => Decimal::round(Decimal::sub($onHand, $reserved), 2),
                ],
            ],
        ]);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'products')) {
            throw new DomainException('Products module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}

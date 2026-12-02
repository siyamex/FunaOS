<?php

namespace App\Modules\Inventory\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use App\Modules\Products\Models\Product;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMove extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'reference',
        'product_id',
        'warehouse_id',
        'location_id',
        'move_type',
        'quantity_delta',
        'unit_cost',
        'lot_serial',
        'source_type',
        'source_id',
        'notes',
        'created_by',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}

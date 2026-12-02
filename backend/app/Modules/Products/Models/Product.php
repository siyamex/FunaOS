<?php

namespace App\Modules\Products\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'category_id',
        'sku',
        'barcode',
        'name',
        'description',
        'product_type',
        'uom',
        'sale_price',
        'cost_price',
        'tax_rate_percent',
        'track_serial_lot',
        'reorder_min_qty',
        'reorder_target_qty',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'track_serial_lot' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }
}

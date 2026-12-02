<?php

namespace App\Modules\Manufacturing\Models;

use App\Modules\Products\Models\Product;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BomLine extends Model
{
    use HasUuids;

    protected $fillable = ['bom_id', 'component_product_id', 'quantity'];

    public function component(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'component_product_id');
    }
}

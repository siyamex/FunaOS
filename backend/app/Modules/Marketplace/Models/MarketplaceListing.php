<?php

namespace App\Modules\Marketplace\Models;

use Illuminate\Database\Eloquent\Model;

class MarketplaceListing extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $primaryKey = 'slug';

    protected $fillable = ['slug', 'name', 'kind', 'publisher', 'is_verified', 'version', 'price_monthly', 'rating', 'description', 'package_payload'];

    protected function casts(): array
    {
        return [
            'is_verified' => 'boolean',
            'package_payload' => 'array',
        ];
    }
}

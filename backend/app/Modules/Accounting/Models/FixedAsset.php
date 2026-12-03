<?php

namespace App\Modules\Accounting\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class FixedAsset extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'asset_code',
        'name',
        'acquisition_date',
        'acquisition_cost',
        'salvage_value',
        'useful_life_months',
        'accumulated_depreciation',
        'status',
        'disposed_at',
        'disposal_amount',
    ];

    protected function casts(): array
    {
        return [
            'acquisition_date' => 'date',
            'disposed_at' => 'date',
            'useful_life_months' => 'integer',
        ];
    }
}

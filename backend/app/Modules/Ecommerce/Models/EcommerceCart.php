<?php

namespace App\Modules\Ecommerce\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class EcommerceCart extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'session_key',
        'customer_email',
        'items',
        'last_activity_at',
    ];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'last_activity_at' => 'datetime',
        ];
    }
}

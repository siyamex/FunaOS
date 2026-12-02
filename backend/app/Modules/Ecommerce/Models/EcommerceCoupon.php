<?php

namespace App\Modules\Ecommerce\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class EcommerceCoupon extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'code', 'discount_percent', 'is_active', 'usage_count'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'usage_count' => 'integer'];
    }
}

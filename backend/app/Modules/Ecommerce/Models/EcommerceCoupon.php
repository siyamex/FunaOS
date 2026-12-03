<?php

namespace App\Modules\Ecommerce\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class EcommerceCoupon extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'code', 'discount_type', 'discount_percent', 'discount_amount', 'is_active', 'expires_at', 'usage_count', 'max_uses'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'usage_count' => 'integer', 'max_uses' => 'integer', 'expires_at' => 'datetime'];
    }
}

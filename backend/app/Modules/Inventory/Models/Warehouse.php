<?php

namespace App\Modules\Inventory\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'code', 'name', 'address', 'is_default'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function locations(): HasMany
    {
        return $this->hasMany(StockLocation::class);
    }
}

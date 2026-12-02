<?php

namespace App\Modules\Assets\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class EnterpriseAsset extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'asset_tag', 'name', 'category', 'location', 'assigned_user_id', 'condition_status', 'next_maintenance_date'];

    protected function casts(): array
    {
        return ['next_maintenance_date' => 'date'];
    }
}

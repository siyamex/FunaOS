<?php

namespace App\Modules\AppBuilder\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CustomAppRecord extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'custom_app_id', 'data', 'created_by'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }
}

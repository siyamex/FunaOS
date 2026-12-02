<?php

namespace App\Modules\Products\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductCategory extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'parent_id', 'name', 'code'];
}

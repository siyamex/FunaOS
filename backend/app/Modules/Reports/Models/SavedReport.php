<?php

namespace App\Modules\Reports\Models;

use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class SavedReport extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'name', 'data_source', 'config', 'created_by'];

    protected function casts(): array
    {
        return ['config' => 'array'];
    }
}

<?php

namespace App\Modules\Projects\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ProjectTimesheet extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'project_id', 'task_id', 'user_id', 'work_date', 'hours', 'is_billable', 'description', 'invoice_id'];

    protected function casts(): array
    {
        return ['work_date' => 'date', 'is_billable' => 'boolean'];
    }
}

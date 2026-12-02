<?php

namespace App\Modules\Projects\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ProjectTask extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'project_id', 'parent_task_id', 'title', 'description', 'stage', 'priority', 'assignee_user_id', 'estimated_hours', 'due_date'];

    protected function casts(): array
    {
        return ['due_date' => 'date'];
    }
}

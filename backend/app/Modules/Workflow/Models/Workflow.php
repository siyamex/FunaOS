<?php

namespace App\Modules\Workflow\Models;

use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Workflow extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'name', 'trigger_event', 'nodes', 'version', 'is_published', 'created_by'];

    protected function casts(): array
        {
        return [
            'nodes' => 'array',
            'version' => 'integer',
            'is_published' => 'boolean',
        ];
    }

    public function executions(): HasMany
    {
        return $this->hasMany(WorkflowExecution::class)->orderByDesc('created_at');
    }
}

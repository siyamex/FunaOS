<?php

namespace App\Modules\Workflow\Models;

use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class WorkflowExecution extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'workflow_id', 'idempotency_key', 'is_dry_run', 'status', 'trigger_payload', 'step_logs'];

    protected function casts(): array
    {
        return [
            'is_dry_run' => 'boolean',
            'trigger_payload' => 'array',
            'step_logs' => 'array',
        ];
    }
}

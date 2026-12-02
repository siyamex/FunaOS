<?php

namespace App\Modules\AiAssistant\Models;

use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AiActionLog extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'user_id',
        'prompt',
        'tool_name',
        'risk_tier',
        'tool_arguments',
        'status',
        'result_payload',
        'approved_by',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'tool_arguments' => 'array',
            'result_payload' => 'array',
            'approved_at' => 'datetime',
        ];
    }
}

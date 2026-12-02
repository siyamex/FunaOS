<?php

namespace App\Modules\Crm\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmStage extends Model
{
    use HasUuids;

    protected $fillable = ['pipeline_id', 'name', 'sequence', 'probability', 'is_won', 'is_lost'];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'probability' => 'integer',
            'is_won' => 'boolean',
            'is_lost' => 'boolean',
        ];
    }

    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(CrmPipeline::class, 'pipeline_id');
    }
}

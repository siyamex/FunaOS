<?php

namespace App\Modules\Accounting\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecurringJournal extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'journal_id',
        'name',
        'frequency',
        'next_run_date',
        'lines',
        'is_active',
        'last_run_at',
    ];

    protected function casts(): array
    {
        return [
            'next_run_date' => 'date',
            'lines' => 'array',
            'is_active' => 'boolean',
            'last_run_at' => 'datetime',
        ];
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }
}

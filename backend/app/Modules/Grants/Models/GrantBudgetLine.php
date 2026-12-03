<?php

namespace App\Modules\Grants\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GrantBudgetLine extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'grant_program_id',
        'category',
        'allocated_amount',
        'spent_amount',
    ];

    public function grantProgram(): BelongsTo
    {
        return $this->belongsTo(GrantProgram::class, 'grant_program_id');
    }
}

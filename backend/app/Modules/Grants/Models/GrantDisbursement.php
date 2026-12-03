<?php

namespace App\Modules\Grants\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GrantDisbursement extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'grant_program_id',
        'purpose',
        'beneficiary_name',
        'amount',
        'disbursed_date',
        'reference_code',
        'budget_line_id',
        'journal_entry_id',
    ];

    protected function casts(): array
    {
        return [
            'disbursed_date' => 'date',
        ];
    }

    public function grantProgram(): BelongsTo
    {
        return $this->belongsTo(GrantProgram::class, 'grant_program_id');
    }
}

<?php

namespace App\Modules\Grants\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GrantProgram extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'grant_code',
        'title',
        'donor_name',
        'total_awarded',
        'total_disbursed',
        'currency_code',
        'start_date',
        'end_date',
        'restricted',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'restricted' => 'boolean',
        ];
    }

    public function disbursements(): HasMany
    {
        return $this->hasMany(GrantDisbursement::class, 'grant_program_id')->orderByDesc('disbursed_date');
    }

    public function budgetLines(): HasMany
    {
        return $this->hasMany(GrantBudgetLine::class, 'grant_program_id')->orderBy('category');
    }
}

<?php

namespace App\Modules\Hr\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'user_id',
        'department_id',
        'manager_id',
        'employee_code',
        'full_name',
        'work_email',
        'job_title',
        'employment_type',
        'status',
        'hire_date',
        'contract_end_date',
        'base_salary',
        'currency_code',
        'annual_leave_balance_days',
    ];

    protected function casts(): array
    {
        return [
            'hire_date' => 'date',
            'contract_end_date' => 'date',
        ];
    }
}

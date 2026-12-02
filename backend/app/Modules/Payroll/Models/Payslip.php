<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Hr\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payslip extends Model
{
    use HasUuids;

    protected $fillable = [
        'payroll_run_id',
        'employee_id',
        'base_salary',
        'overtime_pay',
        'allowances',
        'gross_pay',
        'tax_deduction',
        'pension_deduction',
        'net_pay',
        'calculation_breakdown',
    ];

    protected function casts(): array
    {
        return ['calculation_breakdown' => 'array'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}

<?php

namespace App\Modules\Education\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EducationEnrollment extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'course_id',
        'student_id_code',
        'student_name',
        'status',
        'attendance_percent',
        'grade_letter',
        'invoice_id',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(EducationCourse::class, 'course_id');
    }
}

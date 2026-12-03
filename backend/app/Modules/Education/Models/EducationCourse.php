<?php

namespace App\Modules\Education\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EducationCourse extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'course_code',
        'title',
        'department_name',
        'term_code',
        'credits',
        'tuition_fee',
        'instructor_name',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'credits' => 'integer',
        ];
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(EducationEnrollment::class, 'course_id')->orderBy('student_name');
    }
}

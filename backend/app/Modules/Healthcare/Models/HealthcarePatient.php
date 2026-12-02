<?php

namespace App\Modules\Healthcare\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HealthcarePatient extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'mrn',
        'full_name',
        'date_of_birth',
        'gender',
        'phone',
        'blood_group',
        'allergies',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'allergies' => 'array',
        ];
    }

    public function encounters(): HasMany
    {
        return $this->hasMany(HealthcareEncounter::class, 'patient_id')->orderByDesc('created_at');
    }
}

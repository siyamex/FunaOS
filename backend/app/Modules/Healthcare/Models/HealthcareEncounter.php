<?php

namespace App\Modules\Healthcare\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HealthcareEncounter extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'patient_id',
        'clinician_name',
        'encounter_type',
        'status',
        'scheduled_at',
        'chief_complaint',
        'clinical_notes',
        'vitals',
        'soap_notes',
        'prescriptions',
        'invoice_id',
        'diagnosis_code',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'vitals' => 'array',
            'soap_notes' => 'array',
            'prescriptions' => 'array',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(HealthcarePatient::class, 'patient_id');
    }
}

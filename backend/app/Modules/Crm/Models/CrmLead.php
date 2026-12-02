<?php

namespace App\Modules\Crm\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CrmLead extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'pipeline_id',
        'stage_id',
        'contact_id',
        'assigned_user_id',
        'type',
        'title',
        'contact_name',
        'email',
        'phone',
        'expected_revenue',
        'probability',
        'score',
        'expected_close_date',
        'lost_reason',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'probability' => 'integer',
            'score' => 'integer',
            'expected_close_date' => 'date',
        ];
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(CrmStage::class, 'stage_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(CrmActivity::class, 'lead_id')->orderByDesc('created_at');
    }
}

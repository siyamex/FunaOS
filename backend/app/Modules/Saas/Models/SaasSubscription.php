<?php

namespace App\Modules\Saas\Models;

use App\Core\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaasSubscription extends Model
{
    use HasUuids;

    protected $fillable = ['tenant_id', 'plan_code', 'status', 'max_users', 'max_companies', 'monthly_price', 'trial_ends_at', 'current_period_ends_at'];

    protected function casts(): array
    {
        return ['trial_ends_at' => 'datetime', 'current_period_ends_at' => 'datetime'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}

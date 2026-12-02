<?php

namespace App\Core\Modules\Webhooks\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class WebhookEndpoint extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'name',
        'url',
        'events',
        'secret_encrypted',
        'is_active',
        'last_triggered_at',
        'last_status_code',
    ];

    protected $hidden = ['secret_encrypted'];

    protected function casts(): array
    {
        return [
            'events' => 'array',
            'secret_encrypted' => 'encrypted',
            'is_active' => 'boolean',
            'last_triggered_at' => 'datetime',
            'last_status_code' => 'integer',
        ];
    }
}

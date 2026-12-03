<?php

namespace App\Core\Modules\Webhooks\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebhookDelivery extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'webhook_endpoint_id',
        'event_name',
        'payload',
        'status_code',
        'delivered',
        'response_excerpt',
        'error_message',
        'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status_code' => 'integer',
            'delivered' => 'boolean',
            'delivered_at' => 'datetime',
        ];
    }

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'webhook_endpoint_id');
    }
}

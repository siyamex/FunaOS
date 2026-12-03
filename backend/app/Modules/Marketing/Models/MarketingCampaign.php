<?php

namespace App\Modules\Marketing\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketingCampaign extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'list_id', 'name', 'channel', 'utm_source', 'utm_campaign', 'subject', 'body', 'status', 'recipients_count', 'sent_at', 'scheduled_at'];

    protected function casts(): array
    {
        return ['recipients_count' => 'integer', 'sent_at' => 'datetime', 'scheduled_at' => 'datetime'];
    }

    public function list(): BelongsTo
    {
        return $this->belongsTo(MarketingList::class, 'list_id');
    }
}

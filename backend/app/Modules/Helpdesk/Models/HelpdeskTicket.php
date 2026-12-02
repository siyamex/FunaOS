<?php

namespace App\Modules\Helpdesk\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HelpdeskTicket extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'ticket_number', 'contact_id', 'assigned_user_id', 'subject', 'description', 'priority', 'stage', 'sla_due_at', 'resolved_at', 'csat_rating'];

    protected function casts(): array
    {
        return ['sla_due_at' => 'datetime', 'resolved_at' => 'datetime', 'csat_rating' => 'integer'];
    }

    public function comments(): HasMany
    {
        return $this->hasMany(HelpdeskComment::class, 'ticket_id')->orderBy('created_at');
    }
}

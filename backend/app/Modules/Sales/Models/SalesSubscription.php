<?php

namespace App\Modules\Sales\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesSubscription extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'contact_id',
        'subscription_number',
        'plan_name',
        'billing_cycle',
        'recurring_amount',
        'tax_rate_percent',
        'currency_code',
        'status',
        'next_billing_date',
        'last_billed_at',
        'cycles_billed',
    ];

    protected function casts(): array
    {
        return [
            'next_billing_date' => 'date',
            'last_billed_at' => 'datetime',
            'cycles_billed' => 'integer',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}

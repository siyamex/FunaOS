<?php

namespace App\Modules\Sales\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SalesOrder extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'order_number',
        'version',
        'contact_id',
        'opportunity_id',
        'warehouse_id',
        'status',
        'order_date',
        'valid_until',
        'currency_code',
        'subtotal',
        'tax_total',
        'grand_total',
        'notes',
        'created_by',
        'approved_by',
        'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'order_date' => 'date',
            'valid_until' => 'date',
            'confirmed_at' => 'datetime',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SalesOrderLine::class);
    }
}

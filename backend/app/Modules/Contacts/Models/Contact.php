<?php

namespace App\Modules\Contacts\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Contact extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'parent_contact_id',
        'type',
        'is_customer',
        'is_supplier',
        'name',
        'email',
        'phone',
        'tax_id',
        'address_line1',
        'city',
        'country_code',
        'currency_code',
        'payment_terms_days',
        'credit_limit',
        'loyalty_points',
        'tags',
        'notes',
        'addresses',
    ];

    protected function casts(): array
    {
        return [
            'is_customer' => 'boolean',
            'is_supplier' => 'boolean',
            'payment_terms_days' => 'integer',
            'loyalty_points' => 'integer',
            'tags' => 'array',
            'addresses' => 'array',
        ];
    }
}

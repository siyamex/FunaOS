<?php

namespace App\Modules\Ecommerce\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EcommerceOrder extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'order_number', 'contact_id', 'sales_order_id', 'invoice_id', 'coupon_code', 'subtotal', 'discount_amount', 'tax_total', 'grand_total', 'status', 'shipping_address', 'shipping_carrier', 'tracking_number'];

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}

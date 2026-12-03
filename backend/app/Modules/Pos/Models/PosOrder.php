<?php

namespace App\Modules\Pos\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PosOrder extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'pos_shift_id', 'client_tx_id', 'receipt_number', 'contact_id', 'payment_method', 'cash_amount', 'card_amount', 'subtotal', 'tax_total', 'grand_total', 'refunded_amount', 'invoice_id', 'status'];
}

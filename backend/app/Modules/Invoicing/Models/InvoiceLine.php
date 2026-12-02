<?php

namespace App\Modules\Invoicing\Models;

use App\Modules\Accounting\Models\Account;
use App\Modules\Products\Models\Product;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceLine extends Model
{
    use HasUuids;

    protected $fillable = [
        'invoice_id',
        'product_id',
        'account_id',
        'description',
        'quantity',
        'unit_price',
        'tax_rate_percent',
        'line_subtotal',
        'line_tax',
        'line_total',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}

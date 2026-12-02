<?php

namespace App\Modules\Accounting\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankStatementLine extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'journal_id',
        'transaction_date',
        'description',
        'reference',
        'amount',
        'is_reconciled',
        'matched_payment_id',
    ];

    protected function casts(): array
    {
        return [
            'transaction_date' => 'date',
            'is_reconciled' => 'boolean',
        ];
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    public function matchedPayment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'matched_payment_id');
    }
}

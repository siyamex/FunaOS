<?php

namespace App\Modules\Expenses\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ExpenseClaim extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'claim_number', 'user_id', 'category', 'project_id', 'description', 'receipt_ref', 'expense_date', 'amount', 'currency_code', 'status', 'journal_entry_id', 'approved_by'];

    protected function casts(): array
    {
        return ['expense_date' => 'date'];
    }
}

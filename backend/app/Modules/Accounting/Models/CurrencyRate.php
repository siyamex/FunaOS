<?php

namespace App\Modules\Accounting\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CurrencyRate extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'from_currency', 'to_currency', 'rate', 'effective_date'];

    protected function casts(): array
    {
        return ['effective_date' => 'date'];
    }
}

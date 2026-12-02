<?php

namespace App\Modules\Marketing\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MarketingList extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'name', 'description'];

    public function subscribers(): HasMany
    {
        return $this->hasMany(MarketingSubscriber::class, 'list_id');
    }
}

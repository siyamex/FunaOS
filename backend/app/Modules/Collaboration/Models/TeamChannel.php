<?php

namespace App\Modules\Collaboration\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TeamChannel extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'name', 'description'];

    public function messages(): HasMany
    {
        return $this->hasMany(ChannelMessage::class, 'channel_id')->orderBy('created_at');
    }
}

<?php

namespace App\Modules\AppBuilder\Models;

use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomApp extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'slug', 'name', 'description', 'fields_schema', 'default_view', 'version', 'environment', 'created_by'];

    protected function casts(): array
    {
        return [
            'fields_schema' => 'array',
            'version' => 'integer',
        ];
    }

    public function records(): HasMany
    {
        return $this->hasMany(CustomAppRecord::class)->orderByDesc('created_at');
    }
}

<?php

namespace App\Core\ModuleEngine\Models;

use App\Core\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantModule extends Model
{
    use HasUuids;

    protected $fillable = [
        'tenant_id',
        'module_slug',
        'status',
        'installed_version',
        'config',
        'installed_at',
        'enabled_at',
        'disabled_at',
        'uninstalled_at',
        'installed_by',
    ];

    protected function casts(): array
    {
        return [
            'config' => 'array',
            'installed_at' => 'datetime',
            'enabled_at' => 'datetime',
            'disabled_at' => 'datetime',
            'uninstalled_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_slug', 'slug');
    }
}

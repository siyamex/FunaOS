<?php

namespace App\Modules\AiAssistant\Models;

use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AiProviderConfig extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'provider', 'model_name', 'endpoint_url', 'api_key_encrypted', 'is_default', 'is_active'];

    protected $hidden = ['api_key_encrypted'];

    protected function casts(): array
    {
        return [
            'api_key_encrypted' => 'encrypted',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}

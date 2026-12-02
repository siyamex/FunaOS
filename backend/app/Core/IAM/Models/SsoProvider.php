<?php

namespace App\Core\IAM\Models;

use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class SsoProvider extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'protocol',
        'name',
        'client_id',
        'client_secret_encrypted',
        'discovery_url',
        'saml_idp_metadata_xml',
        'auto_provision_users',
        'is_active',
    ];

    protected $hidden = ['client_secret_encrypted'];

    protected function casts(): array
    {
        return [
            'client_secret_encrypted' => 'encrypted',
            'auto_provision_users' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}

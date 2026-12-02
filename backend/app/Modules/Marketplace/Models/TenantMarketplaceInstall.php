<?php

namespace App\Modules\Marketplace\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class TenantMarketplaceInstall extends Model
{
    use HasUuids;

    protected $fillable = ['tenant_id', 'listing_slug', 'installed_version', 'license_status'];
}

<?php

namespace App\Modules\Website\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class WebsitePage extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'slug', 'title', 'seo_title', 'seo_description', 'sections', 'status', 'version', 'locale'];

    protected function casts(): array
    {
        return ['sections' => 'array', 'version' => 'integer'];
    }
}

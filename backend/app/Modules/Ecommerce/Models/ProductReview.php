<?php

namespace App\Modules\Ecommerce\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ProductReview extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'product_id', 'author_name', 'rating', 'comment'];

    protected function casts(): array
    {
        return ['rating' => 'integer'];
    }
}

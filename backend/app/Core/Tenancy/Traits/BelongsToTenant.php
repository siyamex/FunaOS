<?php

namespace App\Core\Tenancy\Traits;

use App\Core\Tenancy\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder) {
            /** @var CompanyContext $context */
            $context = app(CompanyContext::class);
            if ($context->hasTenant()) {
                $table = $builder->getModel()->getTable();
                $builder->where("{$table}.tenant_id", $context->tenantId());
            }
        });

        static::creating(function (Model $model) {
            /** @var CompanyContext $context */
            $context = app(CompanyContext::class);
            if ($context->hasTenant() && empty($model->getAttribute('tenant_id'))) {
                $model->setAttribute('tenant_id', $context->tenantId());
            }
        });
    }
}

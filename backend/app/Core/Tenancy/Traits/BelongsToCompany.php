<?php

namespace App\Core\Tenancy\Traits;

use App\Core\Tenancy\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $builder) {
            /** @var CompanyContext $context */
            $context = app(CompanyContext::class);
            if ($context->hasCompany()) {
                $table = $builder->getModel()->getTable();
                $builder->where("{$table}.company_id", $context->companyId());
            }
        });

        static::creating(function (Model $model) {
            /** @var CompanyContext $context */
            $context = app(CompanyContext::class);
            if ($context->hasCompany() && empty($model->getAttribute('company_id'))) {
                $model->setAttribute('company_id', $context->companyId());
            }
        });
    }
}

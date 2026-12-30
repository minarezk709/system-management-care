<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant_organization', function (Builder $builder): void {
            /** @var TenantContext $context */
            $context = app(TenantContext::class);

            if ($context->isBypassingRls()) {
                return;
            }

            if ($context->organizationId() !== null) {
                $builder->where(
                    $builder->getModel()->getTable().'.organization_id',
                    $context->organizationId()
                );
            }
        });

        static::creating(function (Model $model): void {
            /** @var TenantContext $context */
            $context = app(TenantContext::class);

            if ($model->getAttribute('organization_id') === null && $context->organizationId() !== null) {
                $model->setAttribute('organization_id', $context->organizationId());
            }
        });
    }
}

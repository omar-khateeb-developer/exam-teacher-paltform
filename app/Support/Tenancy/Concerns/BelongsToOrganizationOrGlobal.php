<?php

namespace App\Support\Tenancy\Concerns;

use App\Support\Tenancy\Exceptions\TenantIsolationViolationException;
use App\Support\Tenancy\Scopes\TenantOrGlobalScope;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;

trait BelongsToOrganizationOrGlobal
{
    public static function bootBelongsToOrganizationOrGlobal(): void
    {
        static::addGlobalScope(new TenantOrGlobalScope);

        static::creating(function (Model $model): void {
            $context = app(TenantContext::class);
            if ($context->isBypassed()) {
                return;
            }

            if ($model->getAttribute('organization_id') === null) {
                $model->setAttribute('organization_id', $context->requireOrganizationId());

                return;
            }

            if ((int) $model->getAttribute('organization_id') !== $context->requireOrganizationId()) {
                throw new TenantIsolationViolationException('Cannot create record for another organization.');
            }
        });
    }
}

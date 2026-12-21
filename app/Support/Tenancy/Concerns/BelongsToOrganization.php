<?php

namespace App\Support\Tenancy\Concerns;

use App\Modules\Organizations\Models\Organization;
use App\Support\Tenancy\Exceptions\TenantIsolationViolationException;
use App\Support\Tenancy\Scopes\TenantScope;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            $context = app(TenantContext::class);

            if ($model->getAttribute('organization_id') === null) {
                $model->setAttribute('organization_id', $context->requireOrganizationId());

                return;
            }

            if (! $context->isBypassed() && $context->organizationId() !== null) {
                if ((int) $model->getAttribute('organization_id') !== $context->organizationId()) {
                    throw new TenantIsolationViolationException('Cannot create record for another organization.');
                }
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }
}

<?php

namespace App\Support\Tenancy\Scopes;

use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);

        if ($context->isBypassed()) {
            return;
        }

        $organizationId = $context->requireOrganizationId();

        $builder->where($model->qualifyColumn('organization_id'), $organizationId);
    }
}

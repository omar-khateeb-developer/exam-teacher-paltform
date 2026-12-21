<?php

namespace App\Support\Tenancy\Scopes;

use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class TenantOrGlobalScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);

        if ($context->isBypassed()) {
            return;
        }

        $organizationId = $context->requireOrganizationId();
        $column = $model->qualifyColumn('organization_id');

        $builder->where(fn (Builder $q) => $q->where($column, $organizationId)->orWhereNull($column));
    }
}

<?php

namespace App\Modules\Sources\Policies;

use App\Models\User;
use App\Modules\Sources\Models\EducationalSource;
use App\Support\Tenancy\TenantContext;

class EducationalSourcePolicy
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function viewAny(User $user): bool
    {
        return $this->tenantContext->hasPermission('sources.view');
    }

    public function view(User $user, EducationalSource $source): bool
    {
        return $source->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('sources.view');
    }

    public function create(User $user): bool
    {
        return $this->tenantContext->hasPermission('sources.manage');
    }

    public function update(User $user, EducationalSource $source): bool
    {
        return $source->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('sources.manage');
    }

    public function delete(User $user, EducationalSource $source): bool
    {
        return $source->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('sources.manage');
    }
}

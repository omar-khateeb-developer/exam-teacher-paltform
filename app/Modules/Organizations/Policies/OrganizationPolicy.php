<?php

namespace App\Modules\Organizations\Policies;

use App\Models\User;
use App\Modules\Organizations\Models\Organization;
use App\Support\Tenancy\TenantContext;

class OrganizationPolicy
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function view(User $user, Organization $organization): bool
    {
        return $organization->id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('organizations.view');
    }

    public function update(User $user, Organization $organization): bool
    {
        return $organization->id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('organizations.update');
    }
}

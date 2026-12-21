<?php

namespace App\Modules\Organizations\Policies;

use App\Models\User;
use App\Modules\Organizations\Models\OrganizationBranch;
use App\Support\Tenancy\TenantContext;

class OrganizationBranchPolicy
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function viewAny(User $user): bool
    {
        return $this->tenantContext->hasPermission('branches.view');
    }

    public function view(User $user, OrganizationBranch $branch): bool
    {
        return $branch->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('branches.view');
    }

    public function create(User $user): bool
    {
        return $this->tenantContext->hasPermission('branches.manage');
    }

    public function update(User $user, OrganizationBranch $branch): bool
    {
        return $branch->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('branches.manage');
    }

    public function delete(User $user, OrganizationBranch $branch): bool
    {
        return $branch->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('branches.manage');
    }
}

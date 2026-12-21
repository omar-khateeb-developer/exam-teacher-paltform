<?php

namespace App\Modules\Memberships\Policies;

use App\Models\User;
use App\Modules\Memberships\Models\OrganizationMembership;
use App\Support\Tenancy\TenantContext;

class MembershipPolicy
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function viewAny(User $user): bool
    {
        return $this->tenantContext->hasPermission('memberships.view');
    }

    public function create(User $user): bool
    {
        return $this->tenantContext->hasPermission('memberships.manage');
    }

    public function update(User $user, OrganizationMembership $membership): bool
    {
        return $membership->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('memberships.manage');
    }
}

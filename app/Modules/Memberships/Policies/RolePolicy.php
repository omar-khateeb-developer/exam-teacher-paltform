<?php

namespace App\Modules\Memberships\Policies;

use App\Models\User;
use App\Modules\Memberships\Models\Role;
use App\Support\Tenancy\TenantContext;

class RolePolicy
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function viewAny(User $user): bool
    {
        return $this->tenantContext->hasPermission('roles.view');
    }

    public function create(User $user): bool
    {
        return $this->tenantContext->hasPermission('roles.manage');
    }

    public function update(User $user, Role $role): bool
    {
        return ! $role->is_system
            && $role->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('roles.manage');
    }
}

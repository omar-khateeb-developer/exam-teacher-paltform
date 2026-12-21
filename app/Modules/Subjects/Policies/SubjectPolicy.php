<?php

namespace App\Modules\Subjects\Policies;

use App\Models\User;
use App\Modules\Subjects\Models\Subject;
use App\Support\Tenancy\TenantContext;

class SubjectPolicy
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function viewAny(User $user): bool
    {
        return $this->tenantContext->hasPermission('subjects.view');
    }

    public function create(User $user): bool
    {
        return $this->tenantContext->hasPermission('subjects.manage');
    }

    public function update(User $user, Subject $subject): bool
    {
        return $subject->organization_id !== null
            && $subject->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('subjects.manage');
    }
}

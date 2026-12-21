<?php

namespace App\Modules\LearningObjectives\Policies;

use App\Models\User;
use App\Modules\LearningObjectives\Models\LearningObjective;
use App\Support\Tenancy\TenantContext;

class LearningObjectivePolicy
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

    public function update(User $user, LearningObjective $objective): bool
    {
        return $objective->organization_id !== null
            && $objective->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('subjects.manage');
    }
}

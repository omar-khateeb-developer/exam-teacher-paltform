<?php

namespace App\Modules\People\Policies;

use App\Models\User;
use App\Modules\Memberships\Models\OrganizationMembership;
use App\Modules\People\Models\TeacherProfile;
use App\Support\Tenancy\TenantContext;

class TeacherProfilePolicy
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function viewAny(User $user): bool
    {
        return $this->tenantContext->hasPermission('teachers.view');
    }

    public function view(User $user, TeacherProfile $teacher): bool
    {
        if (! $this->tenantContext->hasPermission('teachers.view')) {
            return false;
        }

        $orgId = $this->tenantContext->requireOrganizationId();

        return $this->tenantContext->runAsSystem(fn () => OrganizationMembership::query()
            ->where('organization_id', $orgId)
            ->where('user_id', $teacher->user_id)
            ->exists());
    }

    public function create(User $user): bool
    {
        return $this->tenantContext->hasPermission('teachers.manage');
    }
}

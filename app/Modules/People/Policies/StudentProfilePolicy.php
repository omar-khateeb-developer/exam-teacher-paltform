<?php

namespace App\Modules\People\Policies;

use App\Models\User;
use App\Modules\Memberships\Models\OrganizationMembership;
use App\Modules\People\Models\StudentProfile;
use App\Support\Tenancy\TenantContext;

class StudentProfilePolicy
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function viewAny(User $user): bool
    {
        return $this->tenantContext->hasPermission('students.view');
    }

    public function view(User $user, StudentProfile $student): bool
    {
        if (! $this->tenantContext->hasPermission('students.view')) {
            return false;
        }

        return $this->belongsToActiveOrganization($student);
    }

    public function create(User $user): bool
    {
        return $this->tenantContext->hasPermission('students.manage');
    }

    public function update(User $user, StudentProfile $student): bool
    {
        return $this->tenantContext->hasPermission('students.manage')
            && $this->belongsToActiveOrganization($student);
    }

    private function belongsToActiveOrganization(StudentProfile $student): bool
    {
        $orgId = $this->tenantContext->requireOrganizationId();

        return $this->tenantContext->runAsSystem(function () use ($student, $orgId) {
            return OrganizationMembership::query()
                ->where('organization_id', $orgId)
                ->where('user_id', $student->user_id)
                ->exists()
                || $student->enrollments()->withoutGlobalScopes()->where('organization_id', $orgId)->exists();
        });
    }
}

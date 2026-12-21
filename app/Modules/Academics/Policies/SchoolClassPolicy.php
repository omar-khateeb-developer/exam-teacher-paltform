<?php

namespace App\Modules\Academics\Policies;

use App\Models\User;
use App\Modules\Academics\Models\SchoolClass;
use App\Support\Tenancy\TenantContext;

class SchoolClassPolicy
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function viewAny(User $user): bool
    {
        return $this->tenantContext->hasPermission('classes.view');
    }

    public function view(User $user, SchoolClass $schoolClass): bool
    {
        if ($schoolClass->organization_id !== $this->tenantContext->organizationId()) {
            return false;
        }

        if ($this->tenantContext->hasPermission('classes.manage')) {
            return true;
        }

        if (! $this->tenantContext->hasPermission('classes.view')) {
            return false;
        }

        $roleCode = $this->tenantContext->membership()?->role?->code;

        if ($roleCode === 'teacher') {
            $teacherProfileId = $user->teacherProfile()->value('id');

            return $teacherProfileId !== null && $schoolClass->teachers()
                ->where('teacher_profile_id', $teacherProfileId)
                ->exists();
        }

        if ($roleCode === 'student') {
            $studentProfileId = $user->studentProfile()->value('id');

            return $studentProfileId !== null && $schoolClass->enrollments()
                ->where('student_profile_id', $studentProfileId)
                ->exists();
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $this->tenantContext->hasPermission('classes.manage');
    }

    public function update(User $user, SchoolClass $schoolClass): bool
    {
        return $schoolClass->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('classes.manage');
    }

    public function delete(User $user, SchoolClass $schoolClass): bool
    {
        return $schoolClass->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('classes.manage');
    }
}

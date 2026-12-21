<?php

namespace App\Modules\Examinations\Policies;

use App\Models\User;
use App\Modules\Examinations\Models\Examination;
use App\Support\Tenancy\TenantContext;

class ExaminationPolicy
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function viewAny(User $user): bool
    {
        return $this->tenantContext->hasPermission('exams.view');
    }

    public function view(User $user, Examination $exam): bool
    {
        return $exam->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('exams.view');
    }

    public function create(User $user): bool
    {
        return $this->tenantContext->hasPermission('exams.manage');
    }

    public function update(User $user, Examination $exam): bool
    {
        return $exam->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('exams.manage');
    }

    public function monitor(User $user, Examination $exam): bool
    {
        return $exam->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('exams.monitor');
    }

    public function take(User $user, Examination $exam): bool
    {
        return $exam->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('exams.take');
    }
}

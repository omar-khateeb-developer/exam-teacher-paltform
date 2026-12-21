<?php

namespace App\Modules\Grading\Policies;

use App\Models\User;
use App\Modules\Grading\Models\GradingResult;
use App\Support\Tenancy\TenantContext;

class GradingResultPolicy
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function viewAny(User $user): bool
    {
        return $this->tenantContext->hasPermission('grading.view');
    }

    public function review(User $user, GradingResult $result): bool
    {
        return $result->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('grading.review');
    }
}

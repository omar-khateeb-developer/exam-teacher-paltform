<?php

namespace App\Modules\ErrorDetection\Policies;

use App\Models\User;
use App\Modules\ErrorDetection\Models\ErrorRule;
use App\Support\Tenancy\TenantContext;

class ErrorRulePolicy
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function viewAny(User $user): bool
    {
        return $this->tenantContext->hasPermission('grading.view')
            || $this->tenantContext->hasPermission('error_rules.manage');
    }

    public function create(User $user): bool
    {
        return $this->tenantContext->hasPermission('error_rules.manage');
    }

    public function update(User $user, ErrorRule $rule): bool
    {
        return $rule->organization_id !== null
            && $rule->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('error_rules.manage');
    }
}

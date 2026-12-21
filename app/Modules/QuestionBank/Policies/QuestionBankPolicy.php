<?php

namespace App\Modules\QuestionBank\Policies;

use App\Models\User;
use App\Modules\QuestionBank\Models\QuestionBank;
use App\Support\Tenancy\TenantContext;

class QuestionBankPolicy
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function viewAny(User $user): bool
    {
        return $this->tenantContext->hasPermission('questions.view');
    }

    public function view(User $user, QuestionBank $bank): bool
    {
        return $bank->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('questions.view');
    }

    public function create(User $user): bool
    {
        return $this->tenantContext->hasPermission('questions.manage');
    }
}

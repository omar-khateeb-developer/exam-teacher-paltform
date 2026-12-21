<?php

namespace App\Modules\QuestionBank\Policies;

use App\Models\User;
use App\Modules\QuestionBank\Models\Question;
use App\Support\Tenancy\TenantContext;

class QuestionPolicy
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function viewAny(User $user): bool
    {
        return $this->tenantContext->hasPermission('questions.view');
    }

    public function view(User $user, Question $question): bool
    {
        return $question->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('questions.view');
    }

    public function create(User $user): bool
    {
        return $this->tenantContext->hasPermission('questions.manage');
    }

    public function update(User $user, Question $question): bool
    {
        return $question->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('questions.manage');
    }

    public function approve(User $user, Question $question): bool
    {
        return $question->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('questions.approve');
    }
}

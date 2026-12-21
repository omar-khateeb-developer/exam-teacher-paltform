<?php

namespace App\Modules\Content\Policies;

use App\Models\User;
use App\Modules\Content\Models\Topic;
use App\Support\Tenancy\TenantContext;

class TopicPolicy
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

    public function update(User $user, Topic $topic): bool
    {
        return $topic->organization_id !== null
            && $topic->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('subjects.manage');
    }
}

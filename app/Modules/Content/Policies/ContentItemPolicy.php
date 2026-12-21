<?php

namespace App\Modules\Content\Policies;

use App\Models\User;
use App\Modules\Content\Models\ContentItem;
use App\Support\Tenancy\TenantContext;

class ContentItemPolicy
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function viewAny(User $user): bool
    {
        return $this->tenantContext->hasPermission('content.view');
    }

    public function view(User $user, ContentItem $item): bool
    {
        return $item->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('content.view');
    }

    public function create(User $user): bool
    {
        return $this->tenantContext->hasPermission('content.manage');
    }

    public function update(User $user, ContentItem $item): bool
    {
        return $item->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('content.manage');
    }

    public function delete(User $user, ContentItem $item): bool
    {
        return $item->organization_id === $this->tenantContext->organizationId()
            && $this->tenantContext->hasPermission('content.manage');
    }
}

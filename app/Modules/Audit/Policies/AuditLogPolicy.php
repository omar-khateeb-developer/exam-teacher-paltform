<?php

namespace App\Modules\Audit\Policies;

use App\Models\User;
use App\Support\Tenancy\TenantContext;

class AuditLogPolicy
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function viewAny(User $user): bool
    {
        return $this->tenantContext->hasPermission('audit.view');
    }
}

<?php

namespace App\Support\Tenancy;

use App\Modules\Memberships\Models\OrganizationMembership;
use App\Support\Tenancy\Exceptions\MissingTenantContextException;

class TenantContext
{
    private ?int $organizationId = null;

    private ?int $branchId = null;

    private ?OrganizationMembership $membership = null;

    private int $bypassDepth = 0;

    public function set(int $organizationId, ?OrganizationMembership $membership = null, ?int $branchId = null): void
    {
        $this->organizationId = $organizationId;
        $this->membership = $membership;
        $this->branchId = $branchId ?? $membership?->branch_id;
    }

    public function clear(): void
    {
        $this->organizationId = null;
        $this->branchId = null;
        $this->membership = null;
    }

    public function organizationId(): ?int
    {
        return $this->organizationId;
    }

    public function requireOrganizationId(): int
    {
        if ($this->organizationId === null) {
            throw new MissingTenantContextException;
        }

        return $this->organizationId;
    }

    public function branchId(): ?int
    {
        return $this->branchId;
    }

    public function membership(): ?OrganizationMembership
    {
        return $this->membership;
    }

    public function isBypassed(): bool
    {
        return $this->bypassDepth > 0;
    }

    public function hasPermission(string $permissionCode): bool
    {
        if ($this->membership === null) {
            return false;
        }

        $role = $this->membership->role;
        if ($role === null) {
            return false;
        }

        return $role->permissions->contains('code', $permissionCode);
    }

    /**
     * Execute a callback with tenant global scope temporarily bypassed.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runAsSystem(callable $callback): mixed
    {
        $this->bypassDepth++;
        try {
            return $callback();
        } finally {
            $this->bypassDepth--;
        }
    }

    /**
     * Execute a callback under a specific organization context, restoring prior context afterwards.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runForOrganization(int $organizationId, callable $callback, ?OrganizationMembership $membership = null): mixed
    {
        $prevOrgId = $this->organizationId;
        $prevBranchId = $this->branchId;
        $prevMembership = $this->membership;

        $this->set($organizationId, $membership);

        try {
            return $callback();
        } finally {
            $this->organizationId = $prevOrgId;
            $this->branchId = $prevBranchId;
            $this->membership = $prevMembership;
        }
    }
}

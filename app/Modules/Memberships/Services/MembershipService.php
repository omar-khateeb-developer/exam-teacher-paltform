<?php

namespace App\Modules\Memberships\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Memberships\Models\OrganizationMembership;
use App\Modules\Memberships\Models\Role;
use App\Modules\Organizations\Models\OrganizationBranch;
use App\Modules\People\Models\TeacherProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MembershipService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function assignMember(int $organizationId, User $targetUser, string $roleCode, ?int $branchId = null, string $status = 'active'): OrganizationMembership
    {
        return DB::transaction(function () use ($organizationId, $targetUser, $roleCode, $branchId, $status) {
            $role = Role::query()
                ->where('code', $roleCode)
                ->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $organizationId))
                ->orderByRaw('organization_id IS NULL')
                ->first();

            if (! $role) {
                throw ValidationException::withMessages(['role_code' => [__('Invalid role for this organization.')]]);
            }

            if ($branchId !== null) {
                OrganizationBranch::query()->findOrFail($branchId);
            }

            $existingQuery = OrganizationMembership::query()
                ->where('organization_id', $organizationId)
                ->where('user_id', $targetUser->id);

            $branchId === null
                ? $existingQuery->whereNull('branch_id')
                : $existingQuery->where('branch_id', $branchId);

            $existing = $existingQuery->first();
            if ($existing) {
                throw ValidationException::withMessages(['user_id' => [__('User already has a membership for this scope.')]]);
            }

            $membership = OrganizationMembership::query()->create([
                'organization_id' => $organizationId,
                'branch_id' => $branchId,
                'user_id' => $targetUser->id,
                'role_id' => $role->id,
                'status' => $status,
                'joined_at' => $status === 'active' ? now() : null,
            ]);

            if ($role->code === 'teacher') {
                TeacherProfile::query()->firstOrCreate(
                    ['user_id' => $targetUser->id],
                    ['is_independent' => false]
                );
                $targetUser->unsetRelation('teacherProfile');
            }

            $this->auditLogger->record('membership.created', 'organization_membership', $membership->id, null, [
                'user_id' => $targetUser->id,
                'role_code' => $role->code,
                'branch_id' => $branchId,
                'status' => $status,
            ], $organizationId);

            return $membership->load(['user', 'role', 'branch']);
        });
    }

    public function updateMembership(OrganizationMembership $membership, array $data): OrganizationMembership
    {
        $before = $membership->only(['role_id', 'branch_id', 'status']);

        if (isset($data['role_code'])) {
            $role = Role::query()
                ->where('code', $data['role_code'])
                ->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $membership->organization_id))
                ->first();

            if (! $role) {
                throw ValidationException::withMessages(['role_code' => [__('Invalid role for this organization.')]]);
            }
            $data['role_id'] = $role->id;
            unset($data['role_code']);
        }

        if (array_key_exists('branch_id', $data) && $data['branch_id'] !== null) {
            OrganizationBranch::query()->findOrFail((int) $data['branch_id']);
        }

        $membership->update($data);

        $this->auditLogger->record(
            'membership.updated',
            'organization_membership',
            $membership->id,
            $before,
            $membership->only(['role_id', 'branch_id', 'status']),
            $membership->organization_id,
        );

        return $membership->load(['user', 'role', 'branch']);
    }
}

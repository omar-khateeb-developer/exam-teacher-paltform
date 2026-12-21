<?php

namespace App\Modules\People\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Memberships\Models\OrganizationMembership;
use App\Modules\Memberships\Models\Role;
use App\Modules\People\Models\StudentProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StudentOnboardingService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function onboardStudent(int $organizationId, array $data): StudentProfile
    {
        return DB::transaction(function () use ($organizationId, $data) {
            $user = null;
            if (! empty($data['user_id'])) {
                $user = User::query()->findOrFail($data['user_id']);
            } elseif (! empty($data['email'])) {
                $user = User::query()->where('email', $data['email'])->first();
            } elseif (! empty($data['phone'])) {
                $user = User::query()->where('phone', $data['phone'])->first();
            }

            if (! $user) {
                $user = User::query()->create([
                    'name' => $data['name'],
                    'email' => $data['email'] ?? null,
                    'phone' => $data['phone'] ?? null,
                    'password' => $data['password'] ?? Str::random(16),
                    'preferred_locale' => $data['preferred_locale'] ?? 'ar',
                    'status' => 'active',
                ]);
            }

            $profile = StudentProfile::query()->firstOrCreate(
                ['user_id' => $user->id],
                [
                    'global_student_code' => $data['global_student_code'] ?? 'STU-'.Str::upper(Str::random(8)),
                    'birth_year' => $data['birth_year'] ?? null,
                    'is_minor' => $data['is_minor'] ?? true,
                    'guardian_consent_status' => $data['guardian_consent_status'] ?? 'pending',
                ]
            );

            $studentRole = Role::query()->whereNull('organization_id')->where('code', 'student')->firstOrFail();

            OrganizationMembership::query()->firstOrCreate(
                [
                    'organization_id' => $organizationId,
                    'user_id' => $user->id,
                    'branch_id' => $data['branch_id'] ?? null,
                ],
                [
                    'role_id' => $studentRole->id,
                    'status' => 'active',
                    'joined_at' => now(),
                ]
            );

            $this->auditLogger->record('student.onboarded', 'student_profile', $profile->id, null, [
                'user_id' => $user->id,
                'global_student_code' => $profile->global_student_code,
            ], $organizationId);

            return $profile->load('user');
        });
    }
}

<?php

use App\Models\User;
use App\Modules\Academics\Models\SchoolClass;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Memberships\Services\MembershipService;
use App\Modules\Organizations\Services\OrganizationProvisioningService;
use App\Modules\People\Models\StudentProfile;
use App\Modules\People\Models\TeacherProfile;
use App\Modules\People\Services\StudentOnboardingService;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\SystemRolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(SystemRolesAndPermissionsSeeder::class);
});

it('supports global student identity while isolating enrollments between organizations', function () {
    $ownerA = User::factory()->create();
    $ownerB = User::factory()->create();
    $provisioning = app(OrganizationProvisioningService::class);
    $orgA = $provisioning->createOrganization($ownerA, ['name' => 'Org A']);
    $orgB = $provisioning->createOrganization($ownerB, ['name' => 'Org B']);

    $studentUser = User::factory()->create(['email' => 'student@example.com']);
    $onboarding = app(StudentOnboardingService::class);
    $profileA = $onboarding->onboardStudent($orgA->id, ['user_id' => $studentUser->id, 'birth_year' => 2012]);
    $profileB = $onboarding->onboardStudent($orgB->id, ['user_id' => $studentUser->id]);

    expect($profileA->id)->toBe($profileB->id);
    expect(StudentProfile::query()->count())->toBe(1);

    $classA = app(TenantContext::class)->runForOrganization($orgA->id, fn () => SchoolClass::query()->create([
        'academic_year' => '2026', 'name' => 'Grade 7 A',
    ]));
    $classB = app(TenantContext::class)->runForOrganization($orgB->id, fn () => SchoolClass::query()->create([
        'academic_year' => '2026', 'name' => 'Grade 7 B',
    ]));

    $this->actingAs($ownerA, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgA->id)
        ->postJson("/api/v1/classes/{$classA->id}/enrollments", ['student_profile_id' => $profileA->id])
        ->assertCreated();

    $this->actingAs($ownerB, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgB->id)
        ->postJson("/api/v1/classes/{$classB->id}/enrollments", ['student_profile_id' => $profileB->id])
        ->assertCreated();

    // Org A sees ONLY Org A's enrollment on the student
    $res = $this->actingAs($ownerA, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgA->id)
        ->getJson("/api/v1/students/{$profileA->id}");

    $res->assertOk()
        ->assertJsonCount(1, 'data.enrollments')
        ->assertJsonPath('data.enrollments.0.class_id', $classA->id);
});

it('rejects enrolling a student or assigning a teacher who does not belong to the active organization', function () {
    $ownerA = User::factory()->create();
    $ownerB = User::factory()->create();
    $provisioning = app(OrganizationProvisioningService::class);
    $orgA = $provisioning->createOrganization($ownerA, ['name' => 'Org A']);
    $orgB = $provisioning->createOrganization($ownerB, ['name' => 'Org B']);

    $outsiderStudent = app(StudentOnboardingService::class)->onboardStudent($orgB->id, [
        'name' => 'Student B',
        'email' => 'sb@example.com',
    ]);

    $outsiderTeacherUser = User::factory()->create();
    app(MembershipService::class)->assignMember($orgB->id, $outsiderTeacherUser, 'teacher');
    $outsiderTeacher = TeacherProfile::query()->where('user_id', $outsiderTeacherUser->id)->firstOrFail();

    $classRes = $this->actingAs($ownerA, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgA->id)
        ->postJson('/api/v1/classes', ['academic_year' => '2026', 'name' => 'Class A'])
        ->assertCreated();

    $classId = $classRes->json('data.id');

    $this->actingAs($ownerA, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgA->id)
        ->postJson("/api/v1/classes/{$classId}/enrollments", ['student_profile_id' => $outsiderStudent->id])
        ->assertUnprocessable();

    $this->actingAs($ownerA, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgA->id)
        ->postJson("/api/v1/classes/{$classId}/teachers", ['teacher_profile_id' => $outsiderTeacher->id])
        ->assertUnprocessable();

    expect(AuditLog::query()->where('organization_id', $orgA->id)->where('action', 'class.created')->exists())->toBeTrue();
});

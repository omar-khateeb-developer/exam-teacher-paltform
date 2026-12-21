<?php

use App\Models\User;
use App\Modules\Academics\Models\ClassTeacher;
use App\Modules\Academics\Models\SchoolClass;
use App\Modules\Memberships\Services\MembershipService;
use App\Modules\Organizations\Models\OrganizationBranch;
use App\Modules\Organizations\Services\OrganizationProvisioningService;
use App\Modules\People\Models\TeacherProfile;
use App\Support\Tenancy\Exceptions\MissingTenantContextException;
use App\Support\Tenancy\Exceptions\TenantIsolationViolationException;
use App\Support\Tenancy\Jobs\TenantAwareJob;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\SystemRolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(SystemRolesAndPermissionsSeeder::class);
});

it('fails closed when querying or creating tenant-scoped models without TenantContext', function () {
    expect(fn () => OrganizationBranch::query()->count())
        ->toThrow(MissingTenantContextException::class);

    expect(fn () => SchoolClass::query()->create(['academic_year' => '2026', 'name' => 'Class X']))
        ->toThrow(MissingTenantContextException::class);
});

it('blocks creating a record with another organization id inside an active TenantContext', function () {
    $owner = User::factory()->create();
    $provisioning = app(OrganizationProvisioningService::class);
    $orgA = $provisioning->createOrganization($owner, ['name' => 'Org A']);
    $orgB = $provisioning->createOrganization($owner, ['name' => 'Org B']);

    app(TenantContext::class)->runForOrganization($orgA->id, function () use ($orgB) {
        expect(fn () => SchoolClass::query()->create([
            'organization_id' => $orgB->id,
            'academic_year' => '2026',
            'name' => 'Spoofed Class',
        ]))->toThrow(TenantIsolationViolationException::class);
    });
});

it('prevents cross-tenant API access and rejects unauthorized X-Organization-Id headers', function () {
    $ownerA = User::factory()->create();
    $ownerB = User::factory()->create();
    $provisioning = app(OrganizationProvisioningService::class);
    $orgA = $provisioning->createOrganization($ownerA, ['name' => 'Org A']);
    $orgB = $provisioning->createOrganization($ownerB, ['name' => 'Org B']);

    $classB = app(TenantContext::class)->runForOrganization($orgB->id, fn () => SchoolClass::query()->create([
        'academic_year' => '2026',
        'name' => 'Org B Secret Class',
    ]));

    $branchB = app(TenantContext::class)->runForOrganization($orgB->id, fn () => OrganizationBranch::query()->first());

    // Owner A tries to access Org B via header spoofing
    $this->actingAs($ownerA, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgB->id)
        ->getJson('/api/v1/classes')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'TENANT_ACCESS_DENIED');

    // Owner A (in Org A context) tries to read Org B class and branch IDs directly
    $this->actingAs($ownerA, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgA->id)
        ->getJson("/api/v1/classes/{$classB->id}")
        ->assertNotFound();

    $this->actingAs($ownerA, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgA->id)
        ->patchJson("/api/v1/branches/{$branchB->id}", ['name' => 'Hijacked'])
        ->assertNotFound();
});

it('enforces distinct roles for a multi-organization teacher across organizations', function () {
    $ownerA = User::factory()->create();
    $ownerB = User::factory()->create();
    $teacherUser = User::factory()->create();

    $provisioning = app(OrganizationProvisioningService::class);
    $orgA = $provisioning->createOrganization($ownerA, ['name' => 'Org A']);
    $orgB = $provisioning->createOrganization($ownerB, ['name' => 'Org B']);

    $memberships = app(MembershipService::class);
    $memberships->assignMember($orgA->id, $teacherUser, 'org_admin');
    $memberships->assignMember($orgB->id, $teacherUser, 'teacher');

    $teacherProfile = TeacherProfile::query()->firstOrCreate(['user_id' => $teacherUser->id]);

    $assignedClassB = app(TenantContext::class)->runForOrganization($orgB->id, function () use ($teacherProfile) {
        $c1 = SchoolClass::query()->create(['academic_year' => '2026', 'name' => 'Assigned B']);
        SchoolClass::query()->create(['academic_year' => '2026', 'name' => 'Unassigned B']);
        ClassTeacher::query()->create(['class_id' => $c1->id, 'teacher_profile_id' => $teacherProfile->id]);

        return $c1;
    });

    // As org_admin in Org A: can create a class
    $this->actingAs($teacherUser, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgA->id)
        ->postJson('/api/v1/classes', ['academic_year' => '2026', 'name' => 'Class A1'])
        ->assertCreated();

    // As teacher in Org B: cannot create a class, and only sees assigned classes
    $this->actingAs($teacherUser, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgB->id)
        ->postJson('/api/v1/classes', ['academic_year' => '2026', 'name' => 'Unauthorized B'])
        ->assertForbidden();

    $this->actingAs($teacherUser, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgB->id)
        ->getJson('/api/v1/classes')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $assignedClassB->id);
});

it('restores tenant context inside TenantAwareJob', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioningService::class)->createOrganization($owner, ['name' => 'Job Org']);

    $job = new class($org->id) extends TenantAwareJob
    {
        public static ?int $observedOrgId = null;

        protected function handleInTenant(): void
        {
            self::$observedOrgId = app(TenantContext::class)->organizationId();
        }
    };

    $job->handle();

    expect($job::$observedOrgId)->toBe($org->id);
    expect(app(TenantContext::class)->organizationId())->toBeNull();
});

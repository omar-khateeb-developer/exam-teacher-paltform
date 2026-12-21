<?php

use App\Models\User;
use App\Modules\Organizations\Models\OrganizationBranch;
use App\Modules\Organizations\Services\OrganizationProvisioningService;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\SystemRolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(SystemRolesAndPermissionsSeeder::class);
});

it('scopes custom roles to the owning organization and records audit logs', function () {
    $ownerA = User::factory()->create();
    $ownerB = User::factory()->create();
    $provisioning = app(OrganizationProvisioningService::class);
    $orgA = $provisioning->createOrganization($ownerA, ['name' => 'Org A']);
    $orgB = $provisioning->createOrganization($ownerB, ['name' => 'Org B']);

    $this->actingAs($ownerA, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgA->id)
        ->postJson('/api/v1/roles', [
            'code' => 'exam_coordinator',
            'name_ar' => 'منسق اختبارات',
            'name_en' => 'Exam Coordinator',
            'permission_codes' => ['classes.view', 'students.view'],
        ])
        ->assertCreated();

    $this->actingAs($ownerB, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgB->id)
        ->getJson('/api/v1/roles')
        ->assertOk()
        ->assertJsonMissing(['code' => 'exam_coordinator']);

    $this->actingAs($ownerA, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgA->id)
        ->getJson('/api/v1/audit-logs')
        ->assertOk()
        ->assertJsonFragment(['action' => 'role.created']);
});

it('protects the main branch from deletion', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioningService::class)->createOrganization($owner, ['name' => 'Org Main']);
    $mainBranch = app(TenantContext::class)->runForOrganization($org->id, fn () => OrganizationBranch::query()->first());

    $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->deleteJson("/api/v1/branches/{$mainBranch->id}")
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'MAIN_BRANCH_PROTECTED');
});

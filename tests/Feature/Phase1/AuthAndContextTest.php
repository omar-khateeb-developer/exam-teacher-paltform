<?php

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Organizations\Services\OrganizationProvisioningService;
use Database\Seeders\SystemRolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(SystemRolesAndPermissionsSeeder::class);
});

it('registers a user with Arabic RTL defaults and authenticates via API token', function () {
    $res = $this->postJson('/api/v1/auth/register', [
        'name' => 'أحمد المعلم',
        'email' => 'ahmed@example.com',
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
    ]);

    $res->assertCreated()
        ->assertJsonPath('data.user.preferred_locale', 'ar')
        ->assertJsonPath('data.user.preferred_theme', 'light');

    expect($res->json('data.token'))->not->toBeEmpty();
});

it('creates an organization with main branch, owner membership, and audit log', function () {
    $user = User::factory()->create();

    $res = $this->actingAs($user, 'sanctum')
        ->postJson('/api/v1/organizations', [
            'name' => 'أكاديمية النور',
            'type' => 'academy',
        ]);

    $res->assertCreated()
        ->assertJsonPath('data.name', 'أكاديمية النور')
        ->assertJsonPath('data.default_locale', 'ar');

    $orgId = $res->json('data.id');

    $branchesRes = $this->actingAs($user, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgId)
        ->getJson('/api/v1/branches');

    $branchesRes->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.is_main', true);

    expect(AuditLog::query()->where('organization_id', $orgId)->where('action', 'organization.created')->exists())->toBeTrue();
});

it('requires explicit organization context when user belongs to multiple organizations', function () {
    $user = User::factory()->create();
    $provisioning = app(OrganizationProvisioningService::class);
    $orgA = $provisioning->createOrganization($user, ['name' => 'Org A']);
    $orgB = $provisioning->createOrganization($user, ['name' => 'Org B']);

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/v1/branches')
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'ORGANIZATION_CONTEXT_REQUIRED');

    $this->actingAs($user, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgB->id)
        ->getJson('/api/v1/organizations/current')
        ->assertOk()
        ->assertJsonPath('data.id', $orgB->id);
});

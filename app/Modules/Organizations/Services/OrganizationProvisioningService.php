<?php

namespace App\Modules\Organizations\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Memberships\Models\OrganizationMembership;
use App\Modules\Memberships\Models\Role;
use App\Modules\Organizations\Models\Organization;
use App\Modules\Organizations\Models\OrganizationBranch;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrganizationProvisioningService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function createOrganization(User $owner, array $data): Organization
    {
        return DB::transaction(function () use ($owner, $data) {
            $slug = $data['slug'] ?? Str::slug($data['name']).'-'.Str::lower(Str::random(5));

            $organization = Organization::query()->create([
                'name' => $data['name'],
                'slug' => $slug,
                'type' => $data['type'] ?? 'school',
                'country_code' => $data['country_code'] ?? null,
                'default_locale' => $data['default_locale'] ?? 'ar',
                'timezone' => $data['timezone'] ?? 'UTC',
                'status' => 'active',
                'settings_json' => $data['settings'] ?? [],
            ]);

            $this->tenantContext->runForOrganization($organization->id, function () use ($organization, $owner, $data) {
                $mainBranch = OrganizationBranch::query()->create([
                    'organization_id' => $organization->id,
                    'name' => $data['main_branch_name'] ?? 'الفرع الرئيسي',
                    'code' => 'MAIN',
                    'is_main' => true,
                    'status' => 'active',
                ]);

                $ownerRole = Role::query()->whereNull('organization_id')->where('code', 'org_owner')->firstOrFail();

                OrganizationMembership::query()->create([
                    'organization_id' => $organization->id,
                    'branch_id' => $mainBranch->id,
                    'user_id' => $owner->id,
                    'role_id' => $ownerRole->id,
                    'status' => 'active',
                    'joined_at' => now(),
                ]);

                $this->auditLogger->record(
                    'organization.created',
                    'organization',
                    $organization->id,
                    null,
                    ['name' => $organization->name, 'slug' => $organization->slug, 'type' => $organization->type],
                    $organization->id,
                    $owner->id,
                );
            });

            return $organization;
        });
    }
}

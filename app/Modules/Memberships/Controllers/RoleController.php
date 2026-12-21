<?php

namespace App\Modules\Memberships\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Memberships\Models\Permission;
use App\Modules\Memberships\Models\Role;
use App\Modules\Memberships\Resources\RoleResource;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', Role::class);
        $orgId = $this->tenantContext->requireOrganizationId();

        $roles = Role::query()
            ->with('permissions')
            ->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $orgId))
            ->orderByDesc('is_system')
            ->get();

        return response()->json(['data' => RoleResource::collection($roles)]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Role::class);
        $orgId = $this->tenantContext->requireOrganizationId();

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:60', 'alpha_dash', Rule::unique('roles', 'code')->where('organization_id', $orgId)],
            'name_ar' => ['required', 'string', 'max:100'],
            'name_en' => ['required', 'string', 'max:100'],
            'permission_codes' => ['required', 'array', 'min:1'],
            'permission_codes.*' => ['string', 'exists:permissions,code'],
        ]);

        $role = Role::query()->create([
            'organization_id' => $orgId,
            'code' => $validated['code'],
            'name_ar' => $validated['name_ar'],
            'name_en' => $validated['name_en'],
            'is_system' => false,
        ]);

        $permissionIds = Permission::query()->whereIn('code', $validated['permission_codes'])->pluck('id');
        $role->permissions()->sync($permissionIds);

        $this->auditLogger->record('role.created', 'role', $role->id, null, [
            'code' => $role->code,
            'permissions' => $validated['permission_codes'],
        ], $orgId);

        return response()->json(['data' => new RoleResource($role->load('permissions'))], 201);
    }
}

<?php

namespace App\Modules\Memberships\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Memberships\Models\OrganizationMembership;
use App\Modules\Memberships\Resources\MembershipResource;
use App\Modules\Memberships\Services\MembershipService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MembershipController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly MembershipService $membershipService,
    ) {}

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', OrganizationMembership::class);

        $orgId = $this->tenantContext->requireOrganizationId();
        $memberships = OrganizationMembership::query()
            ->forOrganization($orgId)
            ->with(['user', 'role', 'branch'])
            ->latest('id')
            ->paginate(25);

        return response()->json([
            'data' => MembershipResource::collection($memberships->items()),
            'meta' => ['total' => $memberships->total(), 'current_page' => $memberships->currentPage()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', OrganizationMembership::class);

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'role_code' => ['required', 'string', 'max:60'],
            'branch_id' => ['nullable', 'integer'],
            'status' => ['sometimes', 'in:invited,active,suspended'],
        ]);

        $targetUser = User::query()->findOrFail($validated['user_id']);
        $membership = $this->membershipService->assignMember(
            $this->tenantContext->requireOrganizationId(),
            $targetUser,
            $validated['role_code'],
            $validated['branch_id'] ?? null,
            $validated['status'] ?? 'active',
        );

        return response()->json(['data' => new MembershipResource($membership)], 201);
    }

    public function update(Request $request, int $membershipId): JsonResponse
    {
        $orgId = $this->tenantContext->requireOrganizationId();
        $membership = OrganizationMembership::query()
            ->forOrganization($orgId)
            ->findOrFail($membershipId);

        Gate::authorize('update', $membership);

        $validated = $request->validate([
            'role_code' => ['sometimes', 'string', 'max:60'],
            'branch_id' => ['nullable', 'integer'],
            'status' => ['sometimes', 'in:invited,active,suspended'],
        ]);

        $updated = $this->membershipService->updateMembership($membership, $validated);

        return response()->json(['data' => new MembershipResource($updated)]);
    }
}

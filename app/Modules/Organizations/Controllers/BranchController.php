<?php

namespace App\Modules\Organizations\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Organizations\Models\OrganizationBranch;
use App\Modules\Organizations\Requests\StoreBranchRequest;
use App\Modules\Organizations\Resources\BranchResource;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class BranchController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', OrganizationBranch::class);

        $branches = OrganizationBranch::query()->orderByDesc('is_main')->orderBy('name')->paginate(25);

        return response()->json([
            'data' => BranchResource::collection($branches->items()),
            'meta' => ['total' => $branches->total(), 'current_page' => $branches->currentPage()],
        ]);
    }

    public function store(StoreBranchRequest $request): JsonResponse
    {
        Gate::authorize('create', OrganizationBranch::class);

        $branch = OrganizationBranch::query()->create($request->validated());

        $this->auditLogger->record('branch.created', 'organization_branch', $branch->id, null, $branch->toArray());

        return response()->json(['data' => new BranchResource($branch)], 201);
    }

    public function show(int $branchId): JsonResponse
    {
        $branch = OrganizationBranch::query()->findOrFail($branchId);
        Gate::authorize('view', $branch);

        return response()->json(['data' => new BranchResource($branch)]);
    }

    public function update(Request $request, int $branchId): JsonResponse
    {
        $branch = OrganizationBranch::query()->findOrFail($branchId);
        Gate::authorize('update', $branch);

        $orgId = $this->tenantContext->requireOrganizationId();
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'code' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('organization_branches', 'code')->where('organization_id', $orgId)->ignore($branch->id),
            ],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $before = $branch->only(['name', 'code', 'status']);
        $branch->update($validated);
        $this->auditLogger->record('branch.updated', 'organization_branch', $branch->id, $before, $branch->only(['name', 'code', 'status']));

        return response()->json(['data' => new BranchResource($branch)]);
    }

    public function destroy(int $branchId): JsonResponse
    {
        $branch = OrganizationBranch::query()->findOrFail($branchId);
        Gate::authorize('delete', $branch);

        if ($branch->is_main) {
            return response()->json([
                'error' => ['code' => 'MAIN_BRANCH_PROTECTED', 'message' => __('Cannot delete the main organization branch.')],
            ], 422);
        }

        $branch->delete();
        $this->auditLogger->record('branch.deleted', 'organization_branch', $branch->id);

        return response()->json(['data' => ['deleted' => true]]);
    }
}

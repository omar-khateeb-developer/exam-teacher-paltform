<?php

namespace App\Modules\AiGovernance\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AiGovernance\Models\AiOrganizationPolicy;
use App\Modules\AiGovernance\Models\AiUsageLog;
use App\Modules\AiGovernance\Services\AiOrchestrator;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiGovernanceController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AiOrchestrator $orchestrator,
    ) {}

    public function showPolicy(): JsonResponse
    {
        if (! $this->tenantContext->hasPermission('ai.manage')) {
            abort(403);
        }

        $orgId = $this->tenantContext->requireOrganizationId();
        $policy = AiOrganizationPolicy::query()->where('organization_id', $orgId)->first();

        return response()->json([
            'data' => [
                'global_external_enabled' => (bool) config('ai.external_enabled', false),
                'global_local_enabled' => (bool) config('ai.local_enabled', false),
                'policy' => $policy,
                'available_credits' => $this->orchestrator->availableCredits($orgId),
            ],
        ]);
    }

    public function upsertPolicy(Request $request): JsonResponse
    {
        if (! $this->tenantContext->hasPermission('ai.manage')) {
            abort(403);
        }

        $orgId = $this->tenantContext->requireOrganizationId();
        $validated = $request->validate([
            'external_ai_enabled' => ['required', 'boolean'],
            'local_model_enabled' => ['required', 'boolean'],
            'allowed_operations_json' => ['required', 'array'],
            'allowed_operations_json.*' => ['string', 'max:60'],
            'require_human_approval' => ['sometimes', 'boolean'],
            'monthly_budget_cents' => ['sometimes', 'integer', 'min:0'],
        ]);

        $policy = AiOrganizationPolicy::query()->updateOrCreate(
            ['organization_id' => $orgId],
            [...$validated, 'updated_by_user_id' => $request->user()->id]
        );

        return response()->json(['data' => $policy]);
    }

    public function usageLogs(): JsonResponse
    {
        if (! $this->tenantContext->hasPermission('ai.manage')) {
            abort(403);
        }

        return response()->json([
            'data' => AiUsageLog::query()->latest('id')->paginate(25)->items(),
        ]);
    }
}

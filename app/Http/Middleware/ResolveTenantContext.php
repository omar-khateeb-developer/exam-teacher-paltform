<?php

namespace App\Http\Middleware;

use App\Modules\Memberships\Models\OrganizationMembership;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenantContext
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return response()->json([
                'error' => ['code' => 'UNAUTHENTICATED', 'message' => __('Authentication required.')],
            ], 401);
        }

        $requestedOrgId = $this->extractRequestedOrgId($request);

        $membership = $this->tenantContext->runAsSystem(function () use ($user, $requestedOrgId) {
            $query = OrganizationMembership::query()
                ->with(['organization', 'role.permissions'])
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->whereHas('organization', fn ($q) => $q->where('status', 'active'));

            if ($requestedOrgId !== null) {
                return $query->where('organization_id', $requestedOrgId)->first();
            }

            $memberships = $query->limit(2)->get();
            if ($memberships->count() === 1) {
                return $memberships->first();
            }

            return null;
        });

        if ($requestedOrgId !== null && $membership === null) {
            return response()->json([
                'error' => [
                    'code' => 'TENANT_ACCESS_DENIED',
                    'message' => __('You do not have an active membership in this organization.'),
                ],
            ], 403);
        }

        if ($membership === null) {
            return response()->json([
                'error' => [
                    'code' => 'ORGANIZATION_CONTEXT_REQUIRED',
                    'message' => __('Please select an active organization via X-Organization-Id or context switch.'),
                ],
            ], 409);
        }

        $this->tenantContext->set($membership->organization_id, $membership, $membership->branch_id);

        try {
            return $next($request);
        } finally {
            $this->tenantContext->clear();
        }
    }

    private function extractRequestedOrgId(Request $request): ?int
    {
        $headerVal = $request->header('X-Organization-Id');
        if ($headerVal !== null && $headerVal !== '' && ctype_digit((string) $headerVal)) {
            return (int) $headerVal;
        }

        if ($request->hasSession() && $request->session()->has('active_organization_id')) {
            return (int) $request->session()->get('active_organization_id');
        }

        return null;
    }
}

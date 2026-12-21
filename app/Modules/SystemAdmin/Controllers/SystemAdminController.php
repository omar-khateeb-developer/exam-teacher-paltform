<?php

namespace App\Modules\SystemAdmin\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Organizations\Models\Organization;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SystemAdminController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function organizations(Request $request): JsonResponse
    {
        $this->ensureSuperAdmin($request);

        $orgs = $this->tenantContext->runAsSystem(fn () => Organization::query()->latest('id')->paginate(25));

        return response()->json(['data' => $orgs->items()]);
    }

    public function updateOrganizationStatus(Request $request, int $organizationId): JsonResponse
    {
        $this->ensureSuperAdmin($request);

        $validated = $request->validate(['status' => ['required', 'in:active,suspended']]);

        $org = $this->tenantContext->runAsSystem(function () use ($organizationId, $validated, $request) {
            $org = Organization::query()->findOrFail($organizationId);
            $before = ['status' => $org->status];
            $org->update(['status' => $validated['status']]);

            $this->auditLogger->record('admin.organization_status_changed', 'organization', $org->id, $before, $validated, $org->id, $request->user()->id);

            return $org;
        });

        return response()->json(['data' => $org]);
    }

    private function ensureSuperAdmin(Request $request): void
    {
        if (! $request->user()?->is_super_admin) {
            abort(403, __('Super administrator privileges required.'));
        }
    }
}

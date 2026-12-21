<?php

namespace App\Modules\Audit\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Audit\Resources\AuditLogResource;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class AuditLogController extends Controller
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', AuditLog::class);
        $orgId = $this->tenantContext->requireOrganizationId();

        $logs = AuditLog::query()
            ->where('organization_id', $orgId)
            ->with('actor')
            ->latest('id')
            ->paginate(25);

        return response()->json([
            'data' => AuditLogResource::collection($logs->items()),
            'meta' => ['total' => $logs->total(), 'current_page' => $logs->currentPage()],
        ]);
    }
}

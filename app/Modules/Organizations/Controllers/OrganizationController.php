<?php

namespace App\Modules\Organizations\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Organizations\Models\Organization;
use App\Modules\Organizations\Requests\StoreOrganizationRequest;
use App\Modules\Organizations\Requests\UpdateOrganizationRequest;
use App\Modules\Organizations\Resources\OrganizationResource;
use App\Modules\Organizations\Services\OrganizationProvisioningService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class OrganizationController extends Controller
{
    public function __construct(
        private readonly OrganizationProvisioningService $provisioningService,
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function store(StoreOrganizationRequest $request): JsonResponse
    {
        $organization = $this->provisioningService->createOrganization($request->user(), $request->validated());

        if ($request->hasSession()) {
            $request->session()->put('active_organization_id', $organization->id);
        }

        return response()->json(['data' => new OrganizationResource($organization)], 201);
    }

    public function showCurrent(): JsonResponse
    {
        $organization = Organization::query()->findOrFail($this->tenantContext->requireOrganizationId());
        Gate::authorize('view', $organization);

        return response()->json(['data' => new OrganizationResource($organization)]);
    }

    public function updateCurrent(UpdateOrganizationRequest $request): JsonResponse
    {
        $organization = Organization::query()->findOrFail($this->tenantContext->requireOrganizationId());
        Gate::authorize('update', $organization);

        $before = $organization->only(['name', 'country_code', 'default_locale', 'timezone', 'settings_json']);
        $data = $request->validated();
        if (array_key_exists('settings', $data)) {
            $data['settings_json'] = $data['settings'];
            unset($data['settings']);
        }

        $organization->update($data);

        $this->auditLogger->record(
            'organization.updated',
            'organization',
            $organization->id,
            $before,
            $organization->only(['name', 'country_code', 'default_locale', 'timezone', 'settings_json']),
        );

        return response()->json(['data' => new OrganizationResource($organization)]);
    }
}

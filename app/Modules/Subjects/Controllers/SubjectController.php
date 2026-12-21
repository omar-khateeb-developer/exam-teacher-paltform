<?php

namespace App\Modules\Subjects\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Subjects\Models\Subject;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SubjectController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', Subject::class);

        $subjects = Subject::query()->orderBy('name_en')->get();

        return response()->json(['data' => $subjects]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Subject::class);
        $orgId = $this->tenantContext->requireOrganizationId();

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:60', 'alpha_dash', Rule::unique('subjects', 'code')->where('organization_id', $orgId)],
            'name_ar' => ['required', 'string', 'max:120'],
            'name_en' => ['required', 'string', 'max:120'],
            'default_content_language' => ['sometimes', 'in:ar,en'],
        ]);

        $subject = Subject::query()->create($validated);
        $this->auditLogger->record('subject.created', 'subject', $subject->id, null, $subject->toArray());

        return response()->json(['data' => $subject], 201);
    }

    public function update(Request $request, int $subjectId): JsonResponse
    {
        $subject = Subject::query()->findOrFail($subjectId);
        Gate::authorize('update', $subject);
        $orgId = $this->tenantContext->requireOrganizationId();

        $validated = $request->validate([
            'code' => ['sometimes', 'string', 'max:60', 'alpha_dash', Rule::unique('subjects', 'code')->where('organization_id', $orgId)->ignore($subject->id)],
            'name_ar' => ['sometimes', 'string', 'max:120'],
            'name_en' => ['sometimes', 'string', 'max:120'],
            'default_content_language' => ['sometimes', 'in:ar,en'],
        ]);

        $subject->update($validated);
        $this->auditLogger->record('subject.updated', 'subject', $subject->id, null, $validated);

        return response()->json(['data' => $subject]);
    }
}

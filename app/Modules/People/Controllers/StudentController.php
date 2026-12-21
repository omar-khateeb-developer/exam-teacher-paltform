<?php

namespace App\Modules\People\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Memberships\Models\OrganizationMembership;
use App\Modules\People\Models\StudentProfile;
use App\Modules\People\Resources\StudentResource;
use App\Modules\People\Services\StudentOnboardingService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StudentController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly StudentOnboardingService $onboardingService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', StudentProfile::class);
        $orgId = $this->tenantContext->requireOrganizationId();

        $userIds = $this->tenantContext->runAsSystem(fn () => OrganizationMembership::query()
            ->where('organization_id', $orgId)
            ->pluck('user_id'));

        $students = StudentProfile::query()
            ->whereIn('user_id', $userIds)
            ->with(['user', 'enrollments'])
            ->paginate(25);

        return response()->json([
            'data' => StudentResource::collection($students->items()),
            'meta' => ['total' => $students->total(), 'current_page' => $students->currentPage()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', StudentProfile::class);

        $validated = $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'name' => ['required_without:user_id', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:191'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['nullable', 'string', 'min:8'],
            'birth_year' => ['nullable', 'integer', 'min:1950', 'max:2026'],
            'is_minor' => ['sometimes', 'boolean'],
            'guardian_consent_status' => ['sometimes', 'in:pending,approved,not_required'],
            'branch_id' => ['nullable', 'integer'],
        ]);

        $profile = $this->onboardingService->onboardStudent($this->tenantContext->requireOrganizationId(), $validated);

        return response()->json(['data' => new StudentResource($profile)], 201);
    }

    public function show(int $studentProfileId): JsonResponse
    {
        $student = StudentProfile::query()->with(['user', 'enrollments'])->findOrFail($studentProfileId);
        Gate::authorize('view', $student);

        return response()->json(['data' => new StudentResource($student)]);
    }

    public function update(Request $request, int $studentProfileId): JsonResponse
    {
        $student = StudentProfile::query()->findOrFail($studentProfileId);
        Gate::authorize('update', $student);

        $validated = $request->validate([
            'birth_year' => ['nullable', 'integer', 'min:1950', 'max:2026'],
            'is_minor' => ['sometimes', 'boolean'],
            'guardian_consent_status' => ['sometimes', 'in:pending,approved,not_required'],
        ]);

        $before = $student->only(['birth_year', 'is_minor', 'guardian_consent_status']);
        $student->update($validated);

        $this->auditLogger->record(
            'student.updated',
            'student_profile',
            $student->id,
            $before,
            $student->only(['birth_year', 'is_minor', 'guardian_consent_status']),
        );

        return response()->json(['data' => new StudentResource($student->load('user'))]);
    }
}

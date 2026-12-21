<?php

namespace App\Modules\Academics\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academics\Models\ClassEnrollment;
use App\Modules\Academics\Models\ClassTeacher;
use App\Modules\Academics\Models\SchoolClass;
use App\Modules\Academics\Resources\SchoolClassResource;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Memberships\Models\OrganizationMembership;
use App\Modules\Organizations\Models\OrganizationBranch;
use App\Modules\People\Models\StudentProfile;
use App\Modules\People\Models\TeacherProfile;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClassController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SchoolClass::class);

        $user = $request->user();
        $roleCode = $this->tenantContext->membership()?->role?->code;

        $query = SchoolClass::query()->withCount('enrollments')->orderBy('name');

        if (! $this->tenantContext->hasPermission('classes.manage')) {
            if ($roleCode === 'teacher') {
                $teacherProfileId = $user->teacherProfile()->value('id');
                if ($teacherProfileId === null) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereHas('teachers', fn ($q) => $q->where('teacher_profile_id', $teacherProfileId));
                }
            } elseif ($roleCode === 'student') {
                $studentProfileId = $user->studentProfile()->value('id');
                if ($studentProfileId === null) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereHas('enrollments', fn ($q) => $q->where('student_profile_id', $studentProfileId));
                }
            }
        }

        $classes = $query->paginate(25);

        return response()->json([
            'data' => SchoolClassResource::collection($classes->items()),
            'meta' => ['total' => $classes->total(), 'current_page' => $classes->currentPage()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', SchoolClass::class);
        $orgId = $this->tenantContext->requireOrganizationId();

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'academic_year' => ['required', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('classes', 'code')->where('organization_id', $orgId)],
            'status' => ['sometimes', 'in:active,archived'],
        ]);

        if (! empty($validated['branch_id'])) {
            OrganizationBranch::query()->findOrFail($validated['branch_id']);
        }

        $class = SchoolClass::query()->create($validated);
        $this->auditLogger->record('class.created', 'school_class', $class->id, null, $class->toArray());

        return response()->json(['data' => new SchoolClassResource($class)], 201);
    }

    public function show(int $classId): JsonResponse
    {
        $class = SchoolClass::query()->with('teachers')->withCount('enrollments')->findOrFail($classId);
        Gate::authorize('view', $class);

        return response()->json(['data' => new SchoolClassResource($class)]);
    }

    public function update(Request $request, int $classId): JsonResponse
    {
        $class = SchoolClass::query()->findOrFail($classId);
        Gate::authorize('update', $class);
        $orgId = $this->tenantContext->requireOrganizationId();

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'academic_year' => ['sometimes', 'string', 'max:20'],
            'name' => ['sometimes', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('classes', 'code')->where('organization_id', $orgId)->ignore($class->id)],
            'status' => ['sometimes', 'in:active,archived'],
        ]);

        if (! empty($validated['branch_id'])) {
            OrganizationBranch::query()->findOrFail($validated['branch_id']);
        }

        $before = $class->only(['name', 'code', 'academic_year', 'status', 'branch_id']);
        $class->update($validated);
        $this->auditLogger->record('class.updated', 'school_class', $class->id, $before, $class->only(['name', 'code', 'academic_year', 'status', 'branch_id']));

        return response()->json(['data' => new SchoolClassResource($class)]);
    }

    public function destroy(int $classId): JsonResponse
    {
        $class = SchoolClass::query()->findOrFail($classId);
        Gate::authorize('delete', $class);

        $class->delete();
        $this->auditLogger->record('class.deleted', 'school_class', $class->id);

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function assignTeacher(Request $request, int $classId): JsonResponse
    {
        $class = SchoolClass::query()->findOrFail($classId);
        Gate::authorize('update', $class);
        $orgId = $this->tenantContext->requireOrganizationId();

        $validated = $request->validate([
            'teacher_profile_id' => ['required', 'integer', 'exists:teacher_profiles,id'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);

        $teacher = TeacherProfile::query()->findOrFail($validated['teacher_profile_id']);
        $belongs = $this->tenantContext->runAsSystem(fn () => OrganizationMembership::query()
            ->where('organization_id', $orgId)
            ->where('user_id', $teacher->user_id)
            ->where('status', 'active')
            ->exists());

        if (! $belongs) {
            throw ValidationException::withMessages(['teacher_profile_id' => [__('Teacher is not an active member of this organization.')]]);
        }

        $assignment = ClassTeacher::query()->updateOrCreate(
            ['class_id' => $class->id, 'teacher_profile_id' => $teacher->id],
            ['is_primary' => $validated['is_primary'] ?? true]
        );

        $this->auditLogger->record('class.teacher_assigned', 'school_class', $class->id, null, [
            'teacher_profile_id' => $teacher->id,
        ]);

        return response()->json(['data' => ['assignment_id' => $assignment->id]], 201);
    }

    public function enrollStudent(Request $request, int $classId): JsonResponse
    {
        $class = SchoolClass::query()->findOrFail($classId);
        Gate::authorize('update', $class);
        $orgId = $this->tenantContext->requireOrganizationId();

        $validated = $request->validate([
            'student_profile_id' => ['required', 'integer', 'exists:student_profiles,id'],
        ]);

        $student = StudentProfile::query()->findOrFail($validated['student_profile_id']);
        $belongs = $this->tenantContext->runAsSystem(fn () => OrganizationMembership::query()
            ->where('organization_id', $orgId)
            ->where('user_id', $student->user_id)
            ->where('status', 'active')
            ->exists());

        if (! $belongs) {
            throw ValidationException::withMessages(['student_profile_id' => [__('Student is not an active member of this organization.')]]);
        }

        $enrollment = ClassEnrollment::query()->updateOrCreate(
            ['class_id' => $class->id, 'student_profile_id' => $student->id],
            ['status' => 'active', 'enrolled_at' => now(), 'ended_at' => null]
        );

        $this->auditLogger->record('class.student_enrolled', 'school_class', $class->id, null, [
            'student_profile_id' => $student->id,
            'enrollment_id' => $enrollment->id,
        ]);

        return response()->json(['data' => ['enrollment_id' => $enrollment->id, 'status' => $enrollment->status]], 201);
    }

    public function withdrawStudent(int $classId, int $studentProfileId): JsonResponse
    {
        $class = SchoolClass::query()->findOrFail($classId);
        Gate::authorize('update', $class);

        $enrollment = ClassEnrollment::query()
            ->where('class_id', $class->id)
            ->where('student_profile_id', $studentProfileId)
            ->firstOrFail();

        $enrollment->update(['status' => 'withdrawn', 'ended_at' => now()]);
        $this->auditLogger->record('class.student_withdrawn', 'school_class', $class->id, null, [
            'student_profile_id' => $studentProfileId,
        ]);

        return response()->json(['data' => ['status' => 'withdrawn']]);
    }
}

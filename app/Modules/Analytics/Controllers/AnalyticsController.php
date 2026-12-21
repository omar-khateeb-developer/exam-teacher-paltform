<?php

namespace App\Modules\Analytics\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academics\Models\SchoolClass;
use App\Modules\Analytics\Services\AnalyticsService;
use App\Modules\People\Models\StudentProfile;
use App\Modules\QuestionBank\Models\Question;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class AnalyticsController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AnalyticsService $analyticsService,
    ) {}

    public function student(int $studentProfileId): JsonResponse
    {
        $student = StudentProfile::query()->findOrFail($studentProfileId);
        Gate::authorize('view', $student);

        return response()->json([
            'data' => $this->analyticsService->studentSummary($this->tenantContext->requireOrganizationId(), $student),
        ]);
    }

    public function classroom(int $classId): JsonResponse
    {
        $class = SchoolClass::query()->findOrFail($classId);
        Gate::authorize('view', $class);

        return response()->json([
            'data' => $this->analyticsService->classroomSummary($this->tenantContext->requireOrganizationId(), $class),
        ]);
    }

    public function question(int $questionId): JsonResponse
    {
        $question = Question::query()->findOrFail($questionId);
        Gate::authorize('view', $question);

        return response()->json(['data' => $this->analyticsService->questionAnalysis($question)]);
    }
}

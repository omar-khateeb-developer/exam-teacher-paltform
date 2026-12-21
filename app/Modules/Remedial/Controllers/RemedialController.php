<?php

namespace App\Modules\Remedial\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\LearningObjectives\Models\LearningObjective;
use App\Modules\People\Models\StudentProfile;
use App\Modules\Remedial\Models\RemedialAssignment;
use App\Modules\Remedial\Models\RemedialTemplate;
use App\Modules\Remedial\Services\RemedialLearningService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RemedialController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly RemedialLearningService $remedialService,
    ) {}

    public function storeTemplate(Request $request): JsonResponse
    {
        Gate::authorize('create', StudentProfile::class);

        $validated = $request->validate([
            'learning_objective_id' => ['required', 'integer'],
            'error_rule_id' => ['nullable', 'integer'],
            'difficulty_level' => ['sometimes', 'numeric', 'min:1', 'max:5'],
            'template_json' => ['required', 'array'],
            'explanation_body' => ['required', 'string'],
            'is_approved' => ['sometimes', 'boolean'],
        ]);

        LearningObjective::query()->findOrFail($validated['learning_objective_id']);

        $template = RemedialTemplate::query()->create($validated);

        return response()->json(['data' => $template], 201);
    }

    public function assign(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_profile_id' => ['required', 'integer'],
            'learning_objective_id' => ['required', 'integer'],
            'triggered_by_attempt_id' => ['nullable', 'integer'],
            'variables' => ['sometimes', 'array'],
        ]);

        $student = StudentProfile::query()->findOrFail($validated['student_profile_id']);
        Gate::authorize('update', $student);
        $objective = LearningObjective::query()->findOrFail($validated['learning_objective_id']);

        $assignment = $this->remedialService->assignForWeakness(
            $this->tenantContext->requireOrganizationId(),
            $student,
            $objective,
            $validated['triggered_by_attempt_id'] ?? null,
            $validated['variables'] ?? [],
        );

        return response()->json(['data' => $assignment], 201);
    }

    public function complete(int $assignmentId): JsonResponse
    {
        $assignment = RemedialAssignment::query()->findOrFail($assignmentId);
        $student = StudentProfile::query()->findOrFail($assignment->student_profile_id);
        Gate::authorize('update', $student);

        return response()->json(['data' => $this->remedialService->completeAndReassess($assignment)]);
    }
}

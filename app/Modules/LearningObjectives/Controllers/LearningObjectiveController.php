<?php

namespace App\Modules\LearningObjectives\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Content\Models\Topic;
use App\Modules\LearningObjectives\Models\LearningObjective;
use App\Modules\Subjects\Models\Subject;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class LearningObjectiveController extends Controller
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', LearningObjective::class);

        $query = LearningObjective::query()->orderBy('code');
        if ($request->filled('subject_id')) {
            $query->where('subject_id', (int) $request->query('subject_id'));
        }

        return response()->json(['data' => $query->paginate(50)->items()]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', LearningObjective::class);
        $orgId = $this->tenantContext->requireOrganizationId();

        $validated = $request->validate([
            'subject_id' => ['required', 'integer'],
            'topic_id' => ['nullable', 'integer'],
            'educational_level_id' => ['nullable', 'integer', 'exists:educational_levels,id'],
            'grade_id' => ['nullable', 'integer', 'exists:grades,id'],
            'code' => ['required', 'string', 'max:80', Rule::unique('learning_objectives', 'code')->where('organization_id', $orgId)],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'language' => ['sometimes', 'in:ar,en'],
        ]);

        Subject::query()->findOrFail($validated['subject_id']);
        if (! empty($validated['topic_id'])) {
            Topic::query()->findOrFail($validated['topic_id']);
        }

        $objective = LearningObjective::query()->create($validated);

        return response()->json(['data' => $objective], 201);
    }

    public function update(Request $request, int $objectiveId): JsonResponse
    {
        $objective = LearningObjective::query()->findOrFail($objectiveId);
        Gate::authorize('update', $objective);

        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'language' => ['sometimes', 'in:ar,en'],
        ]);

        $objective->update($validated);

        return response()->json(['data' => $objective]);
    }
}

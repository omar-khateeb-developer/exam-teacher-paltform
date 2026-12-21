<?php

namespace App\Modules\Content\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Content\Models\Topic;
use App\Modules\Subjects\Models\Subject;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TopicController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Topic::class);

        $query = Topic::query()->orderBy('title');
        if ($request->filled('subject_id')) {
            $query->where('subject_id', (int) $request->query('subject_id'));
        }

        return response()->json(['data' => $query->paginate(25)->items()]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Topic::class);

        $validated = $request->validate([
            'subject_id' => ['required', 'integer'],
            'parent_topic_id' => ['nullable', 'integer'],
            'educational_level_id' => ['nullable', 'integer', 'exists:educational_levels,id'],
            'grade_id' => ['nullable', 'integer', 'exists:grades,id'],
            'title' => ['required', 'string', 'max:200'],
            'language' => ['sometimes', 'in:ar,en'],
        ]);

        Subject::query()->findOrFail($validated['subject_id']);
        if (! empty($validated['parent_topic_id'])) {
            Topic::query()->findOrFail($validated['parent_topic_id']);
        }

        $topic = Topic::query()->create($validated);

        return response()->json(['data' => $topic], 201);
    }

    public function update(Request $request, int $topicId): JsonResponse
    {
        $topic = Topic::query()->findOrFail($topicId);
        Gate::authorize('update', $topic);

        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'language' => ['sometimes', 'in:ar,en'],
            'educational_level_id' => ['nullable', 'integer', 'exists:educational_levels,id'],
            'grade_id' => ['nullable', 'integer', 'exists:grades,id'],
        ]);

        $topic->update($validated);

        return response()->json(['data' => $topic]);
    }
}

<?php

namespace App\Modules\Content\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Content\Models\ContentItem;
use App\Modules\Content\Models\Topic;
use App\Modules\LearningObjectives\Models\LearningObjective;
use App\Modules\Sources\Models\DocumentChunk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ContentItemController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ContentItem::class);

        $query = ContentItem::query()->latest('id');
        if ($request->filled('topic_id')) {
            $query->where('topic_id', (int) $request->query('topic_id'));
        }
        if ($request->filled('item_type')) {
            $query->where('item_type', $request->query('item_type'));
        }

        $items = $query->paginate(25);

        return response()->json([
            'data' => $items->items(),
            'meta' => ['total' => $items->total(), 'current_page' => $items->currentPage()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', ContentItem::class);

        $validated = $request->validate([
            'topic_id' => ['required', 'integer'],
            'learning_objective_id' => ['nullable', 'integer'],
            'source_chunk_id' => ['nullable', 'integer'],
            'item_type' => ['required', 'in:lesson,grammar_rule,vocabulary,explanation,example,exercise'],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
            'metadata_json' => ['nullable', 'array'],
        ]);

        Topic::query()->findOrFail($validated['topic_id']);
        if (! empty($validated['learning_objective_id'])) {
            LearningObjective::query()->findOrFail($validated['learning_objective_id']);
        }
        if (! empty($validated['source_chunk_id'])) {
            DocumentChunk::query()->findOrFail($validated['source_chunk_id']);
        }

        $item = ContentItem::query()->create($validated);

        return response()->json(['data' => $item], 201);
    }

    public function show(int $itemId): JsonResponse
    {
        $item = ContentItem::query()->findOrFail($itemId);
        Gate::authorize('view', $item);

        return response()->json(['data' => $item]);
    }

    public function update(Request $request, int $itemId): JsonResponse
    {
        $item = ContentItem::query()->findOrFail($itemId);
        Gate::authorize('update', $item);

        $validated = $request->validate([
            'item_type' => ['sometimes', 'in:lesson,grammar_rule,vocabulary,explanation,example,exercise'],
            'title' => ['sometimes', 'string', 'max:255'],
            'body' => ['sometimes', 'string'],
            'metadata_json' => ['nullable', 'array'],
        ]);

        $item->update($validated);

        return response()->json(['data' => $item]);
    }

    public function destroy(int $itemId): JsonResponse
    {
        $item = ContentItem::query()->findOrFail($itemId);
        Gate::authorize('delete', $item);

        $item->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}

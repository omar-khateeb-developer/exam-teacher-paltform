<?php

namespace App\Modules\QuestionBank\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\QuestionBank\Models\Question;
use App\Modules\QuestionBank\Models\QuestionBank;
use App\Modules\QuestionBank\Resources\QuestionResource;
use App\Modules\QuestionBank\Services\QuestionLifecycleService;
use App\Modules\QuestionBank\Services\QuestionService;
use App\Modules\QuestionGeneration\Services\LocalQuestionGeneratorService;
use App\Modules\Sources\Models\DocumentChunk;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class QuestionController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly QuestionService $questionService,
        private readonly QuestionLifecycleService $lifecycleService,
        private readonly LocalQuestionGeneratorService $generatorService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Question::class);

        $query = Question::query()->with(['currentVersion.learningObjectives', 'currentVersion.sourceReferences'])->latest('id');
        if ($request->filled('question_bank_id')) {
            $query->where('question_bank_id', (int) $request->query('question_bank_id'));
        }
        if ($request->filled('question_type')) {
            $query->where('question_type', $request->query('question_type'));
        }
        if ($request->filled('review_status')) {
            $query->where('review_status', $request->query('review_status'));
        }

        $questions = $query->paginate(25);

        return response()->json([
            'data' => QuestionResource::collection($questions->items()),
            'meta' => ['total' => $questions->total(), 'current_page' => $questions->currentPage()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Question::class);

        $validated = $request->validate([
            'question_bank_id' => ['required', 'integer'],
            'question_type' => ['required', Rule::in(Question::TYPES)],
            'subject_id' => ['sometimes', 'integer'],
            'topic_id' => ['nullable', 'integer'],
            'educational_level_id' => ['nullable', 'integer', 'exists:educational_levels,id'],
            'grade_id' => ['nullable', 'integer', 'exists:grades,id'],
            'language' => ['sometimes', 'in:ar,en'],
            'difficulty_level' => ['sometimes', 'numeric', 'min:1', 'max:5'],
            'max_score' => ['sometimes', 'numeric', 'min:0.1', 'max:100'],
            'prompt' => ['required', 'array'],
            'options' => ['nullable', 'array'],
            'answer_key' => ['required', 'array'],
            'grading_rules' => ['nullable', 'array'],
            'explanation' => ['nullable', 'array'],
            'incorrect_explanations' => ['nullable', 'array'],
            'media_paths' => ['nullable', 'array'],
            'tags' => ['nullable', 'array'],
            'learning_objective_ids' => ['nullable', 'array'],
            'learning_objective_ids.*' => ['integer'],
            'source_refs' => ['nullable', 'array'],
        ]);

        $question = $this->questionService->create(
            $this->tenantContext->requireOrganizationId(),
            $request->user()->id,
            $validated,
        );

        return response()->json(['data' => new QuestionResource($question)], 201);
    }

    public function show(int $questionId): JsonResponse
    {
        $question = Question::query()
            ->with(['currentVersion.learningObjectives', 'currentVersion.sourceReferences', 'versions', 'approvalLogs'])
            ->findOrFail($questionId);

        Gate::authorize('view', $question);

        return response()->json(['data' => new QuestionResource($question)]);
    }

    public function update(Request $request, int $questionId): JsonResponse
    {
        $question = Question::query()->findOrFail($questionId);
        Gate::authorize('update', $question);

        $validated = $request->validate([
            'difficulty_level' => ['sometimes', 'numeric', 'min:1', 'max:5'],
            'max_score' => ['sometimes', 'numeric', 'min:0.1', 'max:100'],
            'prompt' => ['sometimes', 'array'],
            'options' => ['nullable', 'array'],
            'answer_key' => ['sometimes', 'array'],
            'grading_rules' => ['nullable', 'array'],
            'explanation' => ['nullable', 'array'],
            'incorrect_explanations' => ['nullable', 'array'],
            'media_paths' => ['nullable', 'array'],
            'tags' => ['nullable', 'array'],
            'learning_objective_ids' => ['nullable', 'array'],
            'source_refs' => ['nullable', 'array'],
            'version_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $this->questionService->createNewVersion($question, $request->user()->id, $validated);

        return response()->json(['data' => new QuestionResource($updated)]);
    }

    public function transitionStatus(Request $request, int $questionId): JsonResponse
    {
        $question = Question::query()->findOrFail($questionId);
        $validated = $request->validate([
            'review_status' => ['required', Rule::in(Question::STATUSES)],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if (in_array($validated['review_status'], ['approved', 'published'], true)) {
            Gate::authorize('approve', $question);
        } else {
            Gate::authorize('update', $question);
        }

        $updated = $this->lifecycleService->transition(
            $question,
            $validated['review_status'],
            $request->user()->id,
            $validated['notes'] ?? null,
        );

        return response()->json(['data' => new QuestionResource($updated)]);
    }

    public function generateLocal(Request $request): JsonResponse
    {
        Gate::authorize('create', Question::class);

        $validated = $request->validate([
            'question_bank_id' => ['required', 'integer'],
            'document_chunk_id' => ['required', 'integer'],
            'learning_objective_id' => ['nullable', 'integer'],
        ]);

        $bank = QuestionBank::query()->findOrFail($validated['question_bank_id']);
        $chunk = DocumentChunk::query()->findOrFail($validated['document_chunk_id']);

        $generated = $this->generatorService->generateFromChunk(
            $chunk,
            $bank,
            $request->user()->id,
            $validated['learning_objective_id'] ?? null,
        );

        return response()->json(['data' => QuestionResource::collection($generated)], 201);
    }
}

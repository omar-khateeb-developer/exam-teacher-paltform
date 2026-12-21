<?php

namespace App\Modules\Examinations\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Examinations\Models\Examination;
use App\Modules\Examinations\Services\ExamPublishingService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ExaminationController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly ExamPublishingService $publishingService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Examination::class);

        $query = Examination::query()->latest('id');
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $exams = $query->paginate(25);

        return response()->json([
            'data' => $exams->items(),
            'meta' => ['total' => $exams->total(), 'current_page' => $exams->currentPage()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Examination::class);

        $validated = $request->validate([
            'class_id' => ['nullable', 'integer'],
            'subject_id' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:255'],
            'mode' => ['sometimes', 'in:traditional,adaptive'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:480'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'max_attempts' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'allow_offline' => ['sometimes', 'boolean'],
            'settings' => ['sometimes', 'array'],
            'settings.question_ids' => ['sometimes', 'array'],
            'settings.question_ids.*' => ['integer'],
            'adaptive_config' => ['nullable', 'array'],
        ]);

        $exam = $this->publishingService->createExamination(
            $this->tenantContext->requireOrganizationId(),
            $request->user()->id,
            $validated,
        );

        return response()->json(['data' => $exam], 201);
    }

    public function show(int $examId): JsonResponse
    {
        $exam = Examination::query()->with('publishedSnapshot')->findOrFail($examId);
        Gate::authorize('view', $exam);

        return response()->json(['data' => $exam]);
    }

    public function publish(Request $request, int $examId): JsonResponse
    {
        $exam = Examination::query()->findOrFail($examId);
        Gate::authorize('update', $exam);

        $published = $this->publishingService->publish($exam, $request->user()->id);

        return response()->json(['data' => $published]);
    }
}

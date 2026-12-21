<?php

namespace App\Modules\Grading\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Grading\Models\GradingResult;
use App\Modules\Grading\Services\GradingEngineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class GradingController extends Controller
{
    public function __construct(private readonly GradingEngineService $gradingEngine) {}

    public function pendingReviews(): JsonResponse
    {
        Gate::authorize('viewAny', GradingResult::class);

        $pending = GradingResult::query()
            ->where('review_status', 'pending_review')
            ->with(['attemptAnswer', 'detectedErrors'])
            ->latest('id')
            ->paginate(25);

        return response()->json([
            'data' => $pending->items(),
            'meta' => ['total' => $pending->total(), 'current_page' => $pending->currentPage()],
        ]);
    }

    public function review(Request $request, int $gradingResultId): JsonResponse
    {
        $result = GradingResult::query()->findOrFail($gradingResultId);
        Gate::authorize('review', $result);

        $validated = $request->validate([
            'final_score' => ['required', 'numeric', 'min:0', 'max:'.$result->max_score],
            'correctness_status' => ['required', 'in:correct,partial,incorrect'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->gradingEngine->reviewResult(
            $result,
            (float) $validated['final_score'],
            $validated['correctness_status'],
            $request->user()->id,
            $validated['notes'] ?? null,
        );

        return response()->json(['data' => $updated]);
    }
}

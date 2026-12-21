<?php

namespace App\Modules\ExamDelivery\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ActivityTracking\Services\ActivityTrackingService;
use App\Modules\AdaptiveTesting\Contracts\AdaptiveSelectorInterface;
use App\Modules\ExamDelivery\Models\AttemptAnswer;
use App\Modules\ExamDelivery\Models\ExamAttempt;
use App\Modules\ExamDelivery\Services\ExamDeliveryService;
use App\Modules\Examinations\Models\Examination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ExamAttemptController extends Controller
{
    public function __construct(
        private readonly ExamDeliveryService $deliveryService,
        private readonly ActivityTrackingService $trackingService,
    ) {}

    public function start(Request $request, int $examId): JsonResponse
    {
        $exam = Examination::query()->with('publishedSnapshot')->findOrFail($examId);
        Gate::authorize('take', $exam);

        $student = $request->user()->studentProfile;
        if (! $student) {
            return response()->json([
                'error' => ['code' => 'STUDENT_PROFILE_REQUIRED', 'message' => __('Student profile is required.')],
            ], 403);
        }

        $attempt = $this->deliveryService->startAttempt($exam, $student);

        return response()->json([
            'data' => [
                'attempt' => $attempt,
                'questions' => $this->deliveryService->studentQuestionsView($attempt),
            ],
        ], 201);
    }

    public function saveAnswer(Request $request, int $attemptId): JsonResponse
    {
        $attempt = $this->ownedAttempt($request, $attemptId);

        $validated = $request->validate([
            'question_version_id' => ['required', 'integer'],
            'answer' => ['nullable', 'array'],
            'idempotency_key' => ['nullable', 'uuid'],
        ]);

        $answer = $this->deliveryService->saveAnswer(
            $attempt,
            (int) $validated['question_version_id'],
            $validated['answer'] ?? null,
            $validated['idempotency_key'] ?? null,
        );

        return response()->json(['data' => $answer]);
    }

    public function submit(Request $request, int $attemptId): JsonResponse
    {
        $attempt = $this->ownedAttempt($request, $attemptId);
        $submitted = $this->deliveryService->submitAttempt($attempt, $request->boolean('is_offline_synced', false));

        return response()->json(['data' => $submitted]);
    }

    public function offlineBundle(Request $request, int $attemptId): JsonResponse
    {
        $attempt = $this->ownedAttempt($request, $attemptId)->load(['examination', 'snapshot', 'answers']);

        if (! $attempt->examination->allow_offline) {
            return response()->json([
                'error' => ['code' => 'OFFLINE_NOT_ALLOWED', 'message' => __('Offline mode is disabled for this examination.')],
            ], 403);
        }

        return response()->json([
            'data' => [
                'attempt_id' => $attempt->id,
                'examination_id' => $attempt->examination_id,
                'expires_at' => $attempt->expires_at?->toIso8601String(),
                'questions' => $this->deliveryService->studentQuestionsView($attempt),
            ],
        ]);
    }

    public function syncOffline(Request $request, int $attemptId): JsonResponse
    {
        $attempt = $this->ownedAttempt($request, $attemptId)->load('examination');

        if (! $attempt->examination->allow_offline) {
            return response()->json([
                'error' => ['code' => 'OFFLINE_NOT_ALLOWED', 'message' => __('Offline mode is disabled for this examination.')],
            ], 403);
        }

        $validated = $request->validate([
            'events' => ['sometimes', 'array'],
            'events.*.idempotency_key' => ['required', 'uuid'],
            'events.*.event_type' => ['required', 'string', 'max:40'],
            'events.*.question_id' => ['nullable', 'integer'],
            'events.*.client_timestamp' => ['nullable', 'date'],
            'events.*.payload' => ['nullable', 'array'],
            'answers' => ['sometimes', 'array'],
            'answers.*.question_version_id' => ['required', 'integer'],
            'answers.*.answer' => ['nullable', 'array'],
            'answers.*.idempotency_key' => ['required', 'uuid'],
            'submit' => ['sometimes', 'boolean'],
        ]);

        $eventsResult = ! empty($validated['events'])
            ? $this->trackingService->ingestBatch($attempt, $validated['events'])
            : ['ingested' => 0, 'duplicates' => 0];

        $answersSynced = 0;
        foreach ($validated['answers'] ?? [] as $item) {
            if (in_array($attempt->status, ['in_progress', 'paused'], true)) {
                $this->deliveryService->saveAnswer(
                    $attempt,
                    (int) $item['question_version_id'],
                    $item['answer'] ?? null,
                    $item['idempotency_key'],
                );
                $answersSynced++;
            }
        }

        $attempt->update(['is_offline_synced' => true]);

        if ($request->boolean('submit', false)) {
            $attempt = $this->deliveryService->submitAttempt($attempt, true);
        }

        return response()->json([
            'data' => [
                'status' => $attempt->status,
                'events' => $eventsResult,
                'answers_synced' => $answersSynced,
            ],
        ]);
    }

    public function nextAdaptive(Request $request, int $attemptId): JsonResponse
    {
        $attempt = $this->ownedAttempt($request, $attemptId)->load('examination');

        if ($attempt->examination->mode !== 'adaptive') {
            return response()->json([
                'error' => ['code' => 'NOT_ADAPTIVE_EXAM', 'message' => __('This examination is not adaptive.')],
            ], 422);
        }

        if (! app()->bound(AdaptiveSelectorInterface::class)) {
            return response()->json([
                'error' => ['code' => 'ADAPTIVE_ENGINE_UNAVAILABLE', 'message' => __('Adaptive engine is not configured.')],
            ], 501);
        }

        $decision = app(AdaptiveSelectorInterface::class)->selectNext($attempt);

        if ($decision['stop']) {
            return response()->json(['data' => ['stop' => true, 'reason_code' => $decision['reason_code']]]);
        }

        $q = $decision['question_snapshot'];
        $nextOrder = (int) $attempt->answers()->max('display_order') + 1;

        AttemptAnswer::query()->firstOrCreate(
            ['exam_attempt_id' => $attempt->id, 'question_version_id' => $q['question_version_id']],
            [
                'organization_id' => $attempt->organization_id,
                'question_id' => $q['question_id'],
                'display_order' => $nextOrder,
            ]
        );

        return response()->json([
            'data' => [
                'stop' => false,
                'reason_code' => $decision['reason_code'],
                'question' => [
                    'display_order' => $nextOrder,
                    'question_id' => $q['question_id'],
                    'question_version_id' => $q['question_version_id'],
                    'question_type' => $q['question_type'],
                    'max_score' => $q['max_score'],
                    'prompt' => $q['prompt'],
                    'options' => $q['options'],
                ],
            ],
        ]);
    }

    private function ownedAttempt(Request $request, int $attemptId): ExamAttempt
    {
        $studentId = $request->user()->studentProfile?->id;

        $attempt = ExamAttempt::query()->findOrFail($attemptId);
        if ($studentId === null || $attempt->student_profile_id !== $studentId) {
            abort(403, __('You do not own this examination attempt.'));
        }

        return $attempt;
    }
}

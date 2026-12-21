<?php

namespace App\Modules\ActivityTracking\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ExamDelivery\Models\ExamAttempt;
use App\Modules\Examinations\Models\Examination;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class LiveMonitorController extends Controller
{
    public function examDashboard(int $examId): JsonResponse
    {
        $exam = Examination::query()->findOrFail($examId);
        Gate::authorize('monitor', $exam);

        $attempts = ExamAttempt::query()
            ->where('examination_id', $exam->id)
            ->with(['studentProfile.user:id,name', 'answers:id,exam_attempt_id,raw_answer_json'])
            ->latest('updated_at')
            ->get()
            ->map(function (ExamAttempt $attempt) {
                $totalQuestions = $attempt->answers->count();
                $answered = $attempt->answers->filter(fn ($a) => $a->raw_answer_json !== null)->count();

                return [
                    'attempt_id' => $attempt->id,
                    'student_profile_id' => $attempt->student_profile_id,
                    'student_name' => $attempt->studentProfile?->user?->name,
                    'status' => $attempt->status,
                    'current_question_id' => $attempt->current_question_id,
                    'answered_count' => $answered,
                    'total_questions' => $totalQuestions,
                    'active_time_seconds' => $attempt->active_time_seconds,
                    'elapsed_seconds' => $attempt->elapsed_seconds,
                    'last_activity_at' => $attempt->updated_at?->toIso8601String(),
                    'is_offline_synced' => $attempt->is_offline_synced,
                ];
            });

        return response()->json(['data' => $attempts]);
    }

    public function attemptTimeline(int $examId, int $attemptId): JsonResponse
    {
        $exam = Examination::query()->findOrFail($examId);
        Gate::authorize('monitor', $exam);

        $attempt = ExamAttempt::query()
            ->where('examination_id', $exam->id)
            ->with(['studentProfile.user:id,name', 'answers.revisions', 'answers.gradingResult', 'events'])
            ->findOrFail($attemptId);

        return response()->json([
            'data' => [
                'attempt_id' => $attempt->id,
                'student_name' => $attempt->studentProfile?->user?->name,
                'status' => $attempt->status,
                'active_time_seconds' => $attempt->active_time_seconds,
                'elapsed_seconds' => $attempt->elapsed_seconds,
                'answers' => $attempt->answers->map(fn ($a) => [
                    'question_id' => $a->question_id,
                    'question_version_id' => $a->question_version_id,
                    'raw_answer' => $a->raw_answer_json,
                    'revision_count' => $a->revision_count,
                    'revisit_count' => $a->revisit_count,
                    'revisions' => $a->revisions,
                    'grading' => $a->gradingResult,
                ]),
                'navigation_history' => $attempt->events,
            ],
        ]);
    }
}

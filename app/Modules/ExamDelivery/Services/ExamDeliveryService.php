<?php

namespace App\Modules\ExamDelivery\Services;

use App\Modules\Academics\Models\ClassEnrollment;
use App\Modules\ActivityTracking\Services\ActivityTrackingService;
use App\Modules\AdaptiveTesting\Contracts\AdaptiveSelectorInterface;
use App\Modules\ExamDelivery\Events\AttemptSubmitted;
use App\Modules\ExamDelivery\Models\AttemptAnswer;
use App\Modules\ExamDelivery\Models\ExamAttempt;
use App\Modules\Examinations\Models\Examination;
use App\Modules\People\Models\StudentProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ExamDeliveryService
{
    public function __construct(private readonly ActivityTrackingService $trackingService) {}

    public function startAttempt(Examination $exam, StudentProfile $student): ExamAttempt
    {
        if ($exam->status !== 'published' || ! $exam->publishedSnapshot) {
            throw ValidationException::withMessages(['examination' => [__('Examination is not published.')]]);
        }

        if ($exam->starts_at && now()->lt($exam->starts_at)) {
            throw ValidationException::withMessages(['examination' => [__('Examination has not started yet.')]]);
        }

        if ($exam->ends_at && now()->gt($exam->ends_at)) {
            throw ValidationException::withMessages(['examination' => [__('Examination window has ended.')]]);
        }

        if ($exam->class_id !== null) {
            $enrolled = ClassEnrollment::query()
                ->where('class_id', $exam->class_id)
                ->where('student_profile_id', $student->id)
                ->where('status', 'active')
                ->exists();

            if (! $enrolled) {
                throw ValidationException::withMessages(['examination' => [__('Student is not enrolled in this examination class.')]]);
            }
        }

        $existingCount = ExamAttempt::query()
            ->where('examination_id', $exam->id)
            ->where('student_profile_id', $student->id)
            ->count();

        $inProgress = ExamAttempt::query()
            ->where('examination_id', $exam->id)
            ->where('student_profile_id', $student->id)
            ->where('status', 'in_progress')
            ->first();

        if ($inProgress) {
            return $inProgress->load('answers');
        }

        if ($existingCount >= $exam->max_attempts) {
            throw ValidationException::withMessages(['examination' => [__('Maximum attempt limit reached.')]]);
        }

        return DB::transaction(function () use ($exam, $student, $existingCount) {
            $snapshot = $exam->publishedSnapshot;
            $startedAt = now();

            $attempt = ExamAttempt::query()->create([
                'organization_id' => $exam->organization_id,
                'examination_id' => $exam->id,
                'exam_snapshot_id' => $snapshot->id,
                'student_profile_id' => $student->id,
                'attempt_number' => $existingCount + 1,
                'status' => 'in_progress',
                'started_at' => $startedAt,
                'expires_at' => $exam->duration_minutes ? $startedAt->copy()->addMinutes($exam->duration_minutes) : null,
                'max_score' => $snapshot->total_max_score,
            ]);

            if ($exam->mode === 'traditional') {
                foreach ($snapshot->questions_payload_json as $item) {
                    AttemptAnswer::query()->create([
                        'organization_id' => $exam->organization_id,
                        'exam_attempt_id' => $attempt->id,
                        'question_id' => $item['question_id'],
                        'question_version_id' => $item['question_version_id'],
                        'display_order' => $item['display_order'],
                    ]);
                }
            } elseif (app()->bound(AdaptiveSelectorInterface::class)) {
                $first = app(AdaptiveSelectorInterface::class)->selectNext($attempt);
                if (! $first['stop'] && isset($first['question_snapshot'])) {
                    AttemptAnswer::query()->create([
                        'organization_id' => $exam->organization_id,
                        'exam_attempt_id' => $attempt->id,
                        'question_id' => $first['question_snapshot']['question_id'],
                        'question_version_id' => $first['question_snapshot']['question_version_id'],
                        'display_order' => 1,
                    ]);
                }
            }

            $this->trackingService->ingestBatch($attempt, [[
                'idempotency_key' => (string) Str::uuid(),
                'event_type' => 'attempt_started',
                'client_timestamp' => $startedAt->toIso8601String(),
            ]]);

            return $attempt->load('answers');
        });
    }

    public function saveAnswer(ExamAttempt $attempt, int $questionVersionId, ?array $answerPayload, ?string $idempotencyKey = null): AttemptAnswer
    {
        if (! in_array($attempt->status, ['in_progress', 'paused'], true)) {
            throw ValidationException::withMessages(['attempt' => [__('Cannot modify answers on a submitted attempt.')]]);
        }

        return DB::transaction(function () use ($attempt, $questionVersionId, $answerPayload, $idempotencyKey) {
            $answer = AttemptAnswer::query()
                ->where('exam_attempt_id', $attempt->id)
                ->where('question_version_id', $questionVersionId)
                ->firstOrFail();

            $prev = $answer->raw_answer_json;
            $eventType = $answerPayload === null ? 'answer_cleared' : ($prev === null ? 'answer_selected' : 'answer_changed');

            $ingest = $this->trackingService->ingestBatch($attempt, [[
                'idempotency_key' => $idempotencyKey ?? (string) Str::uuid(),
                'event_type' => $eventType,
                'question_id' => $answer->question_id,
                'payload' => ['question_version_id' => $questionVersionId],
            ]]);

            // Only append revision when an event was newly ingested (protects offline retry idempotency)
            if ($ingest['ingested'] > 0 || $idempotencyKey === null) {
                $this->trackingService->recordAnswerRevision($attempt, $answer, $prev, $answerPayload);
            }

            return $answer->fresh('revisions');
        });
    }

    public function submitAttempt(ExamAttempt $attempt, bool $isOfflineSynced = false): ExamAttempt
    {
        if (in_array($attempt->status, ['submitted', 'graded'], true)) {
            return $attempt;
        }

        $submittedAt = now();
        $elapsed = max(0, (int) $attempt->started_at->diffInSeconds($submittedAt, false));

        $attempt->update([
            'status' => 'submitted',
            'submitted_at' => $submittedAt,
            'elapsed_seconds' => $elapsed,
            'is_offline_synced' => $attempt->is_offline_synced || $isOfflineSynced,
        ]);

        $this->trackingService->ingestBatch($attempt, [[
            'idempotency_key' => (string) Str::uuid(),
            'event_type' => 'attempt_submitted',
            'payload' => ['offline_synced' => $isOfflineSynced],
        ]]);

        AttemptSubmitted::dispatch($attempt);

        return $attempt->fresh(['answers']);
    }

    /**
     * Build a student-safe exam payload (strips answer_key and explanations before submission).
     *
     * @return array<int, array<string, mixed>>
     */
    public function studentQuestionsView(ExamAttempt $attempt): array
    {
        $snapshotMap = collect($attempt->snapshot->questions_payload_json)->keyBy('question_version_id');

        return $attempt->answers->map(function (AttemptAnswer $answer) use ($snapshotMap) {
            $q = $snapshotMap->get($answer->question_version_id);
            if (! $q) {
                $v = \App\Modules\QuestionBank\Models\QuestionVersion::query()->with('question')->find($answer->question_version_id);
                $q = $v ? [
                    'question_type' => $v->question?->question_type,
                    'max_score' => $v->max_score,
                    'prompt' => $v->prompt_json,
                    'options' => $v->options_json,
                    'media_paths' => $v->media_paths_json,
                ] : [];
            }

            return [
                'display_order' => $answer->display_order,
                'question_id' => $answer->question_id,
                'question_version_id' => $answer->question_version_id,
                'question_type' => $q['question_type'] ?? null,
                'max_score' => $q['max_score'] ?? 1.0,
                'prompt' => $q['prompt'] ?? null,
                'options' => $q['options'] ?? null,
                'media_paths' => $q['media_paths'] ?? null,
                'saved_answer' => $answer->raw_answer_json,
                'is_flagged' => $answer->is_flagged,
            ];
        })->values()->all();
    }
}

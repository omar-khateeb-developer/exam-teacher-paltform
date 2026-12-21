<?php

namespace App\Modules\ActivityTracking\Services;

use App\Modules\ActivityTracking\Events\AttemptActivityBroadcast;
use App\Modules\ActivityTracking\Models\AttemptAnswerRevision;
use App\Modules\ActivityTracking\Models\AttemptEvent;
use App\Modules\ExamDelivery\Models\AttemptAnswer;
use App\Modules\ExamDelivery\Models\ExamAttempt;
use Illuminate\Support\Facades\DB;

class ActivityTrackingService
{
    private const MAX_ACTIVE_STEP_SECONDS = 120;

    /**
     * @param  array<int, array<string, mixed>>  $events
     * @return array{ingested: int, duplicates: int, latest_sequence: int}
     */
    public function ingestBatch(ExamAttempt $attempt, array $events, ?string $sessionTokenHash = null): array
    {
        return DB::transaction(function () use ($attempt, $events, $sessionTokenHash) {
            $lastEvent = AttemptEvent::query()
                ->where('exam_attempt_id', $attempt->id)
                ->orderByDesc('server_sequence')
                ->first();

            $seq = $lastEvent?->server_sequence ?? 0;
            $prevTimestamp = $lastEvent?->server_timestamp;
            $ingested = 0;
            $duplicates = 0;
            $broadcastQueue = [];

            foreach ($events as $item) {
                $idempotencyKey = (string) $item['idempotency_key'];

                $exists = AttemptEvent::query()
                    ->where('exam_attempt_id', $attempt->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->exists();

                if ($exists) {
                    $duplicates++;

                    continue;
                }

                $seq++;
                $now = now();
                $questionId = isset($item['question_id']) ? (int) $item['question_id'] : null;
                $eventType = (string) $item['event_type'];

                $event = AttemptEvent::query()->create([
                    'organization_id' => $attempt->organization_id,
                    'exam_attempt_id' => $attempt->id,
                    'student_profile_id' => $attempt->student_profile_id,
                    'question_id' => $questionId,
                    'event_type' => $eventType,
                    'server_sequence' => $seq,
                    'server_timestamp' => $now,
                    'client_timestamp' => $item['client_timestamp'] ?? null,
                    'idempotency_key' => $idempotencyKey,
                    'session_token_hash' => $sessionTokenHash,
                    'payload_json' => $item['payload'] ?? null,
                ]);

                $this->applyEventSideEffects($attempt, $event, $prevTimestamp);
                $prevTimestamp = $now;
                $ingested++;
                $broadcastQueue[] = $event;
            }

            foreach ($broadcastQueue as $ev) {
                AttemptActivityBroadcast::dispatch(
                    $attempt->organization_id,
                    $attempt->examination_id,
                    $attempt->id,
                    $attempt->student_profile_id,
                    $ev->event_type,
                    $ev->question_id,
                    $ev->server_sequence,
                    $ev->server_timestamp->toIso8601String(),
                );
            }

            return ['ingested' => $ingested, 'duplicates' => $duplicates, 'latest_sequence' => $seq];
        });
    }

    public function recordAnswerRevision(
        ExamAttempt $attempt,
        AttemptAnswer $answer,
        ?array $previousAnswer,
        ?array $newAnswer,
        ?int $attemptEventId = null,
    ): AttemptAnswerRevision {
        $nextRevision = (int) $answer->revision_count + 1;

        $revision = AttemptAnswerRevision::query()->create([
            'organization_id' => $attempt->organization_id,
            'attempt_answer_id' => $answer->id,
            'exam_attempt_id' => $attempt->id,
            'revision_sequence' => $nextRevision,
            'previous_answer_json' => $previousAnswer,
            'new_answer_json' => $newAnswer,
            'attempt_event_id' => $attemptEventId,
            'created_at' => now(),
        ]);

        $answer->update([
            'raw_answer_json' => $newAnswer,
            'revision_count' => $nextRevision,
            'first_answered_at' => $answer->first_answered_at ?? now(),
            'last_answered_at' => now(),
        ]);

        return $revision;
    }

    private function applyEventSideEffects(ExamAttempt $attempt, AttemptEvent $event, mixed $prevTimestamp): void
    {
        if ($prevTimestamp !== null) {
            $delta = max(0, (int) $prevTimestamp->diffInSeconds($event->server_timestamp, false));
            // Cap idle gaps so inactivity is never misclassified as active thinking time (Part 12.5)
            $activeDelta = min($delta, self::MAX_ACTIVE_STEP_SECONDS);
            if ($activeDelta > 0) {
                $attempt->increment('active_time_seconds', $activeDelta);
            }
        }

        if ($event->question_id === null) {
            return;
        }

        $answer = AttemptAnswer::query()
            ->where('exam_attempt_id', $attempt->id)
            ->where('question_id', $event->question_id)
            ->first();

        if (! $answer) {
            return;
        }

        if ($event->event_type === 'question_viewed') {
            $attempt->update(['current_question_id' => $event->question_id]);
            if ($answer->first_viewed_at === null) {
                $answer->update(['first_viewed_at' => $event->server_timestamp]);
            }
        } elseif ($event->event_type === 'question_revisited') {
            $attempt->update(['current_question_id' => $event->question_id]);
            $answer->increment('revisit_count');
        } elseif ($event->event_type === 'question_flagged') {
            $answer->update(['is_flagged' => (bool) ($event->payload_json['flagged'] ?? true)]);
        }
    }
}

<?php

namespace App\Modules\QuestionBank\Services;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\QuestionBank\Models\Question;
use App\Modules\QuestionBank\Models\QuestionApprovalLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuestionLifecycleService
{
    private const ALLOWED_TRANSITIONS = [
        'draft' => ['under_review'],
        'under_review' => ['approved', 'draft'],
        'approved' => ['published', 'draft'],
        'published' => ['archived', 'draft'],
        'archived' => ['draft'],
    ];

    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function transition(Question $question, string $toStatus, int $actorUserId, ?string $notes = null): Question
    {
        $fromStatus = $question->review_status;
        $allowed = self::ALLOWED_TRANSITIONS[$fromStatus] ?? [];

        if (! in_array($toStatus, $allowed, true)) {
            throw ValidationException::withMessages([
                'review_status' => [__("Cannot transition question from {$fromStatus} to {$toStatus}.")],
            ]);
        }

        return DB::transaction(function () use ($question, $fromStatus, $toStatus, $actorUserId, $notes) {
            $question->update(['review_status' => $toStatus]);

            if ($toStatus === 'approved' && $question->currentVersion) {
                $question->currentVersion->update([
                    'approved_by_user_id' => $actorUserId,
                    'approved_at' => now(),
                ]);
            }

            QuestionApprovalLog::query()->create([
                'organization_id' => $question->organization_id,
                'question_id' => $question->id,
                'question_version_id' => $question->current_version_id,
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'actor_user_id' => $actorUserId,
                'notes' => $notes,
                'created_at' => now(),
            ]);

            $this->auditLogger->record('question.status_changed', 'question', $question->id, [
                'review_status' => $fromStatus,
            ], [
                'review_status' => $toStatus,
                'notes' => $notes,
            ], $question->organization_id, $actorUserId);

            return $question->fresh(['currentVersion', 'approvalLogs']);
        });
    }
}

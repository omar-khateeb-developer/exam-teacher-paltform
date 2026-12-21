<?php

namespace App\Modules\Examinations\Services;

use App\Modules\Academics\Models\SchoolClass;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Examinations\Models\Examination;
use App\Modules\Examinations\Models\ExamSnapshot;
use App\Modules\QuestionBank\Models\Question;
use App\Modules\Subjects\Models\Subject;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExamPublishingService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function createExamination(int $organizationId, int $actorUserId, array $data): Examination
    {
        Subject::query()->findOrFail($data['subject_id']);
        if (! empty($data['class_id'])) {
            SchoolClass::query()->findOrFail($data['class_id']);
        }

        $exam = Examination::query()->create([
            'organization_id' => $organizationId,
            'class_id' => $data['class_id'] ?? null,
            'subject_id' => $data['subject_id'],
            'created_by_user_id' => $actorUserId,
            'title' => $data['title'],
            'mode' => $data['mode'] ?? 'traditional',
            'status' => 'draft',
            'duration_minutes' => $data['duration_minutes'] ?? 30,
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
            'max_attempts' => $data['max_attempts'] ?? 1,
            'allow_offline' => ($data['mode'] ?? 'traditional') === 'adaptive' ? false : ($data['allow_offline'] ?? false),
            'settings_json' => array_merge([
                'shuffle_questions' => false,
                'shuffle_options' => false,
                'allow_navigation' => true,
                'allow_review' => true,
                'question_ids' => [],
            ], $data['settings'] ?? []),
            'adaptive_config_json' => $data['adaptive_config'] ?? null,
        ]);

        $this->auditLogger->record('examination.created', 'examination', $exam->id, null, [
            'title' => $exam->title,
            'mode' => $exam->mode,
        ], $organizationId, $actorUserId);

        return $exam;
    }

    public function publish(Examination $exam, int $actorUserId): Examination
    {
        $questionIds = $exam->settings_json['question_ids'] ?? [];
        if ($exam->mode === 'traditional' && count($questionIds) < 1) {
            throw ValidationException::withMessages(['question_ids' => [__('Traditional exam requires at least 1 published question.')]]);
        }

        return DB::transaction(function () use ($exam, $actorUserId, $questionIds) {
            $questions = Question::query()
                ->with(['currentVersion.learningObjectives'])
                ->whereIn('id', $questionIds)
                ->get()
                ->keyBy('id');

            $payload = [];
            $totalMaxScore = 0.0;

            foreach ($questionIds as $index => $qId) {
                $question = $questions->get((int) $qId);
                if (! $question || ! in_array($question->review_status, ['approved', 'published'], true) || ! $question->currentVersion) {
                    throw ValidationException::withMessages([
                        'question_ids' => [__("Question {$qId} must be approved or published before exam publication.")],
                    ]);
                }

                $v = $question->currentVersion;
                $totalMaxScore += (float) $v->max_score;
                $payload[] = [
                    'display_order' => $index + 1,
                    'question_id' => $question->id,
                    'question_version_id' => $v->id,
                    'question_type' => $question->question_type,
                    'difficulty_level' => $v->difficulty_level,
                    'max_score' => $v->max_score,
                    'prompt' => $v->prompt_json,
                    'options' => $v->options_json,
                    'answer_key' => $v->answer_key_json,
                    'grading_rules' => $v->grading_rules_json,
                    'explanation' => $v->explanation_json,
                    'incorrect_explanations' => $v->incorrect_explanations_json,
                    'media_paths' => $v->media_paths_json,
                    'learning_objective_ids' => $v->learningObjectives->pluck('id')->values()->all(),
                ];
            }

            $nextSnapshotVersion = (int) $exam->snapshots()->max('snapshot_version') + 1;

            $snapshot = ExamSnapshot::query()->create([
                'organization_id' => $exam->organization_id,
                'examination_id' => $exam->id,
                'snapshot_version' => $nextSnapshotVersion,
                'config_json' => [
                    'mode' => $exam->mode,
                    'duration_minutes' => $exam->duration_minutes,
                    'allow_offline' => $exam->allow_offline,
                    'settings' => $exam->settings_json,
                    'adaptive_config' => $exam->adaptive_config_json,
                ],
                'questions_payload_json' => $payload,
                'total_max_score' => $exam->mode === 'adaptive'
                    ? (float) (($exam->adaptive_config_json['max_questions'] ?? 10) * 1.0)
                    : $totalMaxScore,
                'created_by_user_id' => $actorUserId,
                'created_at' => now(),
            ]);

            $exam->update([
                'status' => 'published',
                'published_snapshot_id' => $snapshot->id,
            ]);

            $this->auditLogger->record('examination.published', 'examination', $exam->id, null, [
                'snapshot_id' => $snapshot->id,
                'snapshot_version' => $snapshot->snapshot_version,
            ], $exam->organization_id, $actorUserId);

            return $exam->fresh('publishedSnapshot');
        });
    }
}

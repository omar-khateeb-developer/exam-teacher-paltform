<?php

namespace App\Modules\QuestionBank\Services;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\LearningObjectives\Models\LearningObjective;
use App\Modules\QuestionBank\Models\Question;
use App\Modules\QuestionBank\Models\QuestionApprovalLog;
use App\Modules\QuestionBank\Models\QuestionBank;
use App\Modules\QuestionBank\Models\QuestionSourceRef;
use App\Modules\QuestionBank\Models\QuestionVersion;
use App\Modules\Sources\Models\EducationalSource;
use App\Modules\Sources\Models\SourceDocument;
use App\Modules\Subjects\Models\Subject;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuestionService
{
    public function __construct(
        private readonly QuestionPayloadValidator $payloadValidator,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function create(int $organizationId, int $actorUserId, array $data): Question
    {
        $this->payloadValidator->validate(
            $data['question_type'],
            $data['prompt'],
            $data['options'] ?? null,
            $data['answer_key'],
            $data['media_paths'] ?? null,
        );

        return DB::transaction(function () use ($organizationId, $actorUserId, $data) {
            $bank = QuestionBank::query()->findOrFail($data['question_bank_id']);
            Subject::query()->findOrFail($data['subject_id'] ?? $bank->subject_id);

            $question = Question::query()->create([
                'organization_id' => $organizationId,
                'question_bank_id' => $bank->id,
                'question_type' => $data['question_type'],
                'subject_id' => $data['subject_id'] ?? $bank->subject_id,
                'topic_id' => $data['topic_id'] ?? null,
                'educational_level_id' => $data['educational_level_id'] ?? null,
                'grade_id' => $data['grade_id'] ?? null,
                'language' => $data['language'] ?? 'en',
                'creation_method' => $data['creation_method'] ?? 'manual',
                'review_status' => 'draft',
                'created_by_user_id' => $actorUserId,
            ]);

            $version = $this->createVersion($question, 1, $actorUserId, $data);
            $question->update(['current_version_id' => $version->id]);

            QuestionApprovalLog::query()->create([
                'organization_id' => $organizationId,
                'question_id' => $question->id,
                'question_version_id' => $version->id,
                'from_status' => 'new',
                'to_status' => 'draft',
                'actor_user_id' => $actorUserId,
                'notes' => 'Initial draft version',
                'created_at' => now(),
            ]);

            $this->auditLogger->record('question.created', 'question', $question->id, null, [
                'question_type' => $question->question_type,
                'version_id' => $version->id,
            ], $organizationId, $actorUserId);

            return $question->load(['currentVersion.learningObjectives', 'currentVersion.sourceReferences']);
        });
    }

    public function createNewVersion(Question $question, int $actorUserId, array $data): Question
    {
        $current = $question->currentVersion()->firstOrFail();

        $prompt = $data['prompt'] ?? $current->prompt_json;
        $options = array_key_exists('options', $data) ? $data['options'] : $current->options_json;
        $answerKey = $data['answer_key'] ?? $current->answer_key_json;
        $mediaPaths = array_key_exists('media_paths', $data) ? $data['media_paths'] : $current->media_paths_json;

        $this->payloadValidator->validate($question->question_type, $prompt, $options, $answerKey, $mediaPaths);

        return DB::transaction(function () use ($question, $current, $actorUserId, $data, $prompt, $options, $answerKey, $mediaPaths) {
            $nextNumber = (int) $question->versions()->max('version_number') + 1;

            $versionPayload = [
                'difficulty_level' => $data['difficulty_level'] ?? $current->difficulty_level,
                'max_score' => $data['max_score'] ?? $current->max_score,
                'prompt' => $prompt,
                'options' => $options,
                'answer_key' => $answerKey,
                'grading_rules' => $data['grading_rules'] ?? $current->grading_rules_json,
                'explanation' => $data['explanation'] ?? $current->explanation_json,
                'incorrect_explanations' => $data['incorrect_explanations'] ?? $current->incorrect_explanations_json,
                'media_paths' => $mediaPaths,
                'tags' => $data['tags'] ?? $current->tags_json,
                'learning_objective_ids' => $data['learning_objective_ids']
                    ?? $current->learningObjectives()->pluck('learning_objectives.id')->all(),
                'source_refs' => $data['source_refs'] ?? $current->sourceReferences->map(fn ($r) => [
                    'source_id' => $r->source_id,
                    'source_document_id' => $r->source_document_id,
                    'page_number' => $r->page_number,
                    'section_label' => $r->section_label,
                    'excerpt' => $r->excerpt,
                    'learning_objective_id' => $r->learning_objective_id,
                ])->all(),
            ];

            $version = $this->createVersion($question, $nextNumber, $actorUserId, $versionPayload);

            $prevStatus = $question->review_status;
            $question->update([
                'current_version_id' => $version->id,
                'review_status' => 'draft',
            ]);

            QuestionApprovalLog::query()->create([
                'organization_id' => $question->organization_id,
                'question_id' => $question->id,
                'question_version_id' => $version->id,
                'from_status' => $prevStatus,
                'to_status' => 'draft',
                'actor_user_id' => $actorUserId,
                'notes' => $data['version_notes'] ?? "Created version {$nextNumber}",
                'created_at' => now(),
            ]);

            return $question->load(['currentVersion.learningObjectives', 'currentVersion.sourceReferences']);
        });
    }

    private function createVersion(Question $question, int $versionNumber, int $actorUserId, array $data): QuestionVersion
    {
        $version = QuestionVersion::query()->create([
            'organization_id' => $question->organization_id,
            'question_id' => $question->id,
            'version_number' => $versionNumber,
            'difficulty_level' => $data['difficulty_level'] ?? 2.50,
            'max_score' => $data['max_score'] ?? 1.00,
            'prompt_json' => $data['prompt'],
            'options_json' => $data['options'] ?? null,
            'answer_key_json' => $data['answer_key'],
            'grading_rules_json' => $data['grading_rules'] ?? ['case_sensitive' => false, 'trim_whitespace' => true],
            'explanation_json' => $data['explanation'] ?? null,
            'incorrect_explanations_json' => $data['incorrect_explanations'] ?? null,
            'media_paths_json' => $data['media_paths'] ?? null,
            'tags_json' => $data['tags'] ?? [],
            'created_by_user_id' => $actorUserId,
        ]);

        foreach ($data['learning_objective_ids'] ?? [] as $loId) {
            $lo = LearningObjective::query()->findOrFail((int) $loId);
            $version->learningObjectives()->attach($lo->id, [
                'organization_id' => $question->organization_id,
                'weight' => 1.00,
            ]);
        }

        foreach ($data['source_refs'] ?? [] as $ref) {
            if (empty($ref['source_id'])) {
                throw ValidationException::withMessages(['source_refs' => [__('Source reference requires source_id.')]]);
            }
            $source = EducationalSource::query()->findOrFail((int) $ref['source_id']);
            if (! empty($ref['source_document_id'])) {
                SourceDocument::query()->where('source_id', $source->id)->findOrFail((int) $ref['source_document_id']);
            }
            QuestionSourceRef::query()->create([
                'organization_id' => $question->organization_id,
                'question_version_id' => $version->id,
                'source_id' => $source->id,
                'source_document_id' => $ref['source_document_id'] ?? null,
                'page_number' => $ref['page_number'] ?? null,
                'section_label' => $ref['section_label'] ?? null,
                'excerpt' => $ref['excerpt'] ?? null,
                'learning_objective_id' => $ref['learning_objective_id'] ?? null,
            ]);
        }

        return $version;
    }
}

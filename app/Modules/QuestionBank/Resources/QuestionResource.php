<?php

namespace App\Modules\QuestionBank\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class QuestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'question_bank_id' => $this->question_bank_id,
            'question_type' => $this->question_type,
            'subject_id' => $this->subject_id,
            'topic_id' => $this->topic_id,
            'educational_level_id' => $this->educational_level_id,
            'grade_id' => $this->grade_id,
            'language' => $this->language,
            'creation_method' => $this->creation_method,
            'review_status' => $this->review_status,
            'current_version_id' => $this->current_version_id,
            'current_version' => $this->whenLoaded('currentVersion', fn () => [
                'id' => $this->currentVersion->id,
                'version_number' => $this->currentVersion->version_number,
                'difficulty_level' => $this->currentVersion->difficulty_level,
                'max_score' => $this->currentVersion->max_score,
                'prompt' => $this->currentVersion->prompt_json,
                'options' => $this->currentVersion->options_json,
                'answer_key' => $this->currentVersion->answer_key_json,
                'grading_rules' => $this->currentVersion->grading_rules_json,
                'explanation' => $this->currentVersion->explanation_json,
                'incorrect_explanations' => $this->currentVersion->incorrect_explanations_json,
                'media_paths' => $this->currentVersion->media_paths_json,
                'tags' => $this->currentVersion->tags_json,
                'learning_objective_ids' => $this->currentVersion->relationLoaded('learningObjectives')
                    ? $this->currentVersion->learningObjectives->pluck('id')->values()
                    : [],
                'source_references' => $this->currentVersion->relationLoaded('sourceReferences')
                    ? $this->currentVersion->sourceReferences
                    : [],
            ]),
        ];
    }
}

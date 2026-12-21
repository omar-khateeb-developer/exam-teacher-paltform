<?php

namespace App\Modules\QuestionBank\Models;

use App\Modules\LearningObjectives\Models\LearningObjective;
use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuestionVersion extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'question_id',
        'version_number',
        'difficulty_level',
        'max_score',
        'prompt_json',
        'options_json',
        'answer_key_json',
        'grading_rules_json',
        'explanation_json',
        'incorrect_explanations_json',
        'media_paths_json',
        'tags_json',
        'created_by_user_id',
        'approved_by_user_id',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'difficulty_level' => 'float',
            'max_score' => 'float',
            'prompt_json' => 'array',
            'options_json' => 'array',
            'answer_key_json' => 'array',
            'grading_rules_json' => 'array',
            'explanation_json' => 'array',
            'incorrect_explanations_json' => 'array',
            'media_paths_json' => 'array',
            'tags_json' => 'array',
            'approved_at' => 'datetime',
        ];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class, 'question_id');
    }

    public function learningObjectives(): BelongsToMany
    {
        return $this->belongsToMany(
            LearningObjective::class,
            'question_objective_links',
            'question_version_id',
            'learning_objective_id'
        )->withPivot(['organization_id', 'weight']);
    }

    public function sourceReferences(): HasMany
    {
        return $this->hasMany(QuestionSourceRef::class, 'question_version_id');
    }
}

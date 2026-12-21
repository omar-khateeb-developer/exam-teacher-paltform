<?php

namespace App\Modules\Mastery\Models;

use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class SkillObservation extends Model
{
    use BelongsToOrganization;

    public $timestamps = false;

    protected $fillable = [
        'organization_id',
        'student_profile_id',
        'learning_objective_id',
        'grading_result_id',
        'is_correct',
        'score_ratio',
        'question_difficulty',
        'evidence_reliability',
        'observed_at',
    ];

    protected function casts(): array
    {
        return [
            'is_correct' => 'boolean',
            'score_ratio' => 'float',
            'question_difficulty' => 'float',
            'evidence_reliability' => 'float',
            'observed_at' => 'datetime',
        ];
    }
}

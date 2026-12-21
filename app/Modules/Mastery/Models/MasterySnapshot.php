<?php

namespace App\Modules\Mastery\Models;

use App\Modules\LearningObjectives\Models\LearningObjective;
use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MasterySnapshot extends Model
{
    use BelongsToOrganization;

    public $timestamps = false;

    protected $fillable = [
        'organization_id',
        'student_profile_id',
        'learning_objective_id',
        'mastery_score',
        'confidence',
        'trend_status',
        'model_used',
        'evidence_count',
        'evidence_refs_json',
        'computed_at',
    ];

    protected function casts(): array
    {
        return [
            'mastery_score' => 'float',
            'confidence' => 'float',
            'evidence_refs_json' => 'array',
            'computed_at' => 'datetime',
        ];
    }

    public function learningObjective(): BelongsTo
    {
        return $this->belongsTo(LearningObjective::class, 'learning_objective_id');
    }
}

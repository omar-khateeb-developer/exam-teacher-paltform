<?php

namespace App\Modules\Remedial\Models;

use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class RemedialAssignment extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'student_profile_id',
        'learning_objective_id',
        'remedial_template_id',
        'triggered_by_attempt_id',
        'status',
        'pre_mastery_score',
        'post_mastery_score',
        'exercise_payload_json',
        'assigned_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'pre_mastery_score' => 'float',
            'post_mastery_score' => 'float',
            'exercise_payload_json' => 'array',
            'assigned_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}

<?php

namespace App\Modules\AdaptiveTesting\Models;

use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class AdaptiveDecision extends Model
{
    use BelongsToOrganization;

    public const UPDATED_AT = null;

    protected $fillable = [
        'organization_id',
        'exam_attempt_id',
        'step_number',
        'selected_question_version_id',
        'algorithm_name',
        'reason_code',
        'input_evidence_json',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'input_evidence_json' => 'array',
            'created_at' => 'datetime',
        ];
    }
}

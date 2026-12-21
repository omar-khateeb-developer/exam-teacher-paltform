<?php

namespace App\Modules\ErrorDetection\Models;

use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DetectedError extends Model
{
    use BelongsToOrganization;

    public const UPDATED_AT = null;

    protected $fillable = [
        'organization_id',
        'grading_result_id',
        'student_profile_id',
        'error_rule_id',
        'certainty_tier',
        'confidence',
        'evidence_span_json',
        'explanation',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'confidence' => 'float',
            'evidence_span_json' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(ErrorRule::class, 'error_rule_id');
    }
}

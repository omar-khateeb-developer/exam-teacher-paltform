<?php

namespace App\Modules\Grading\Models;

use App\Modules\ErrorDetection\Models\DetectedError;
use App\Modules\ExamDelivery\Models\AttemptAnswer;
use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GradingResult extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'attempt_answer_id',
        'exam_attempt_id',
        'auto_score',
        'final_score',
        'max_score',
        'correctness_status',
        'grading_method',
        'confidence',
        'applied_rules_json',
        'explanation',
        'review_status',
        'reviewed_by_user_id',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'auto_score' => 'float',
            'final_score' => 'float',
            'max_score' => 'float',
            'confidence' => 'float',
            'applied_rules_json' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function attemptAnswer(): BelongsTo
    {
        return $this->belongsTo(AttemptAnswer::class, 'attempt_answer_id');
    }

    public function detectedErrors(): HasMany
    {
        return $this->hasMany(DetectedError::class, 'grading_result_id');
    }
}

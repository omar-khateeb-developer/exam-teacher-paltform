<?php

namespace App\Modules\ExamDelivery\Models;

use App\Modules\ActivityTracking\Models\AttemptAnswerRevision;
use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AttemptAnswer extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'exam_attempt_id',
        'question_id',
        'question_version_id',
        'display_order',
        'raw_answer_json',
        'normalized_answer_json',
        'is_flagged',
        'revision_count',
        'first_viewed_at',
        'first_answered_at',
        'last_answered_at',
        'active_time_seconds',
        'revisit_count',
    ];

    protected function casts(): array
    {
        return [
            'raw_answer_json' => 'array',
            'normalized_answer_json' => 'array',
            'is_flagged' => 'boolean',
            'first_viewed_at' => 'datetime',
            'first_answered_at' => 'datetime',
            'last_answered_at' => 'datetime',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(ExamAttempt::class, 'exam_attempt_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(AttemptAnswerRevision::class, 'attempt_answer_id')->orderBy('revision_sequence');
    }

    public function gradingResult(): HasOne
    {
        return $this->hasOne(\App\Modules\Grading\Models\GradingResult::class, 'attempt_answer_id');
    }
}

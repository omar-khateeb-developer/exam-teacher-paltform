<?php

namespace App\Modules\QuestionBank\Models;

use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Question extends Model
{
    use BelongsToOrganization, SoftDeletes;

    public const TYPES = [
        'mcq', 'true_false', 'fill_blank', 'sentence_correction',
        'matching', 'ordering', 'short_answer', 'long_answer',
        'essay', 'listening', 'speaking', 'image_based',
    ];

    public const STATUSES = ['draft', 'under_review', 'approved', 'published', 'archived'];

    protected $fillable = [
        'organization_id',
        'question_bank_id',
        'question_type',
        'subject_id',
        'topic_id',
        'educational_level_id',
        'grade_id',
        'language',
        'creation_method',
        'review_status',
        'current_version_id',
        'created_by_user_id',
    ];

    public function bank(): BelongsTo
    {
        return $this->belongsTo(QuestionBank::class, 'question_bank_id');
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class, 'current_version_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(QuestionVersion::class, 'question_id')->orderByDesc('version_number');
    }

    public function approvalLogs(): HasMany
    {
        return $this->hasMany(QuestionApprovalLog::class, 'question_id')->orderByDesc('id');
    }
}

<?php

namespace App\Modules\ExamDelivery\Models;

use App\Modules\Examinations\Models\Examination;
use App\Modules\Examinations\Models\ExamSnapshot;
use App\Modules\People\Models\StudentProfile;
use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamAttempt extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'examination_id',
        'exam_snapshot_id',
        'student_profile_id',
        'attempt_number',
        'status',
        'started_at',
        'submitted_at',
        'expires_at',
        'active_time_seconds',
        'elapsed_seconds',
        'total_score',
        'max_score',
        'is_offline_synced',
        'current_question_id',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
            'expires_at' => 'datetime',
            'total_score' => 'float',
            'max_score' => 'float',
            'is_offline_synced' => 'boolean',
        ];
    }

    public function examination(): BelongsTo
    {
        return $this->belongsTo(Examination::class, 'examination_id');
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(ExamSnapshot::class, 'exam_snapshot_id');
    }

    public function studentProfile(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class, 'student_profile_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(AttemptAnswer::class, 'exam_attempt_id')->orderBy('display_order');
    }

    public function events(): HasMany
    {
        return $this->hasMany(\App\Modules\ActivityTracking\Models\AttemptEvent::class, 'exam_attempt_id')->orderBy('server_sequence');
    }
}

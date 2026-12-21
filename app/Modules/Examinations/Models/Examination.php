<?php

namespace App\Modules\Examinations\Models;

use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Examination extends Model
{
    use BelongsToOrganization, SoftDeletes;

    protected $fillable = [
        'organization_id',
        'class_id',
        'subject_id',
        'created_by_user_id',
        'title',
        'mode',
        'status',
        'duration_minutes',
        'starts_at',
        'ends_at',
        'max_attempts',
        'allow_offline',
        'settings_json',
        'adaptive_config_json',
        'published_snapshot_id',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'allow_offline' => 'boolean',
            'settings_json' => 'array',
            'adaptive_config_json' => 'array',
        ];
    }

    public function publishedSnapshot(): BelongsTo
    {
        return $this->belongsTo(ExamSnapshot::class, 'published_snapshot_id');
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(ExamSnapshot::class, 'examination_id')->orderByDesc('snapshot_version');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(\App\Modules\ExamDelivery\Models\ExamAttempt::class, 'examination_id');
    }
}

<?php

namespace App\Modules\Sources\Models;

use App\Models\User;
use App\Modules\Content\Models\Topic;
use App\Modules\Subjects\Models\Subject;
use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class EducationalSource extends Model
{
    use BelongsToOrganization, SoftDeletes;

    protected $fillable = [
        'organization_id',
        'owner_user_id',
        'subject_id',
        'educational_level_id',
        'grade_id',
        'topic_id',
        'language',
        'source_type',
        'title',
        'external_url',
        'raw_text',
        'processing_status',
        'processing_error',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class, 'topic_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(SourceDocument::class, 'source_id');
    }
}

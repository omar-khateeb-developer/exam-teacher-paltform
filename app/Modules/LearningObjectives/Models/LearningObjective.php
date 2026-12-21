<?php

namespace App\Modules\LearningObjectives\Models;

use App\Modules\Content\Models\Topic;
use App\Modules\Subjects\Models\Subject;
use App\Support\Tenancy\Concerns\BelongsToOrganizationOrGlobal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LearningObjective extends Model
{
    use BelongsToOrganizationOrGlobal;

    protected $fillable = [
        'organization_id',
        'subject_id',
        'topic_id',
        'educational_level_id',
        'grade_id',
        'code',
        'title',
        'description',
        'language',
    ];

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class, 'topic_id');
    }
}

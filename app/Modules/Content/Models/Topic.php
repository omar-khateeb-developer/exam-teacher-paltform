<?php

namespace App\Modules\Content\Models;

use App\Modules\Subjects\Models\Subject;
use App\Support\Tenancy\Concerns\BelongsToOrganizationOrGlobal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Topic extends Model
{
    use BelongsToOrganizationOrGlobal, SoftDeletes;

    protected $fillable = [
        'organization_id',
        'subject_id',
        'parent_topic_id',
        'educational_level_id',
        'grade_id',
        'title',
        'language',
    ];

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_topic_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_topic_id');
    }
}

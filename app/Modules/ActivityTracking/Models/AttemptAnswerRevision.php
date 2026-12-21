<?php

namespace App\Modules\ActivityTracking\Models;

use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class AttemptAnswerRevision extends Model
{
    use BelongsToOrganization;

    public const UPDATED_AT = null;

    protected $fillable = [
        'organization_id',
        'attempt_answer_id',
        'exam_attempt_id',
        'revision_sequence',
        'previous_answer_json',
        'new_answer_json',
        'attempt_event_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_answer_json' => 'array',
            'new_answer_json' => 'array',
            'created_at' => 'datetime',
        ];
    }
}

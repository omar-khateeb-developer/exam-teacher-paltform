<?php

namespace App\Modules\ActivityTracking\Models;

use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class AttemptEvent extends Model
{
    use BelongsToOrganization;

    public $timestamps = false;

    protected $fillable = [
        'organization_id',
        'exam_attempt_id',
        'student_profile_id',
        'question_id',
        'event_type',
        'server_sequence',
        'server_timestamp',
        'client_timestamp',
        'idempotency_key',
        'session_token_hash',
        'payload_json',
    ];

    protected function casts(): array
    {
        return [
            'server_timestamp' => 'datetime',
            'client_timestamp' => 'datetime',
            'payload_json' => 'array',
        ];
    }
}

<?php

namespace App\Modules\Examinations\Models;

use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamSnapshot extends Model
{
    use BelongsToOrganization;

    public const UPDATED_AT = null;

    protected $fillable = [
        'organization_id',
        'examination_id',
        'snapshot_version',
        'config_json',
        'questions_payload_json',
        'total_max_score',
        'created_by_user_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'config_json' => 'array',
            'questions_payload_json' => 'array',
            'total_max_score' => 'float',
            'created_at' => 'datetime',
        ];
    }

    public function examination(): BelongsTo
    {
        return $this->belongsTo(Examination::class, 'examination_id');
    }
}

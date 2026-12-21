<?php

namespace App\Modules\AiGovernance\Models;

use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class AiUsageLog extends Model
{
    use BelongsToOrganization;

    public const UPDATED_AT = null;

    protected $fillable = [
        'organization_id',
        'actor_user_id',
        'operation_type',
        'tier_used',
        'provider',
        'model_name',
        'input_tokens',
        'output_tokens',
        'cost_cents',
        'credits_deducted',
        'status',
        'pii_scrubbed',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'pii_scrubbed' => 'boolean',
            'created_at' => 'datetime',
        ];
    }
}

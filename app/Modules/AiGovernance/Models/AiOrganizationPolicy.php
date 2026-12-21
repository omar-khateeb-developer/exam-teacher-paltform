<?php

namespace App\Modules\AiGovernance\Models;

use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class AiOrganizationPolicy extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'external_ai_enabled',
        'local_model_enabled',
        'allowed_operations_json',
        'require_human_approval',
        'monthly_budget_cents',
        'updated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'external_ai_enabled' => 'boolean',
            'local_model_enabled' => 'boolean',
            'allowed_operations_json' => 'array',
            'require_human_approval' => 'boolean',
        ];
    }
}

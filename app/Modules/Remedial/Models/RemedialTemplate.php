<?php

namespace App\Modules\Remedial\Models;

use App\Support\Tenancy\Concerns\BelongsToOrganizationOrGlobal;
use Illuminate\Database\Eloquent\Model;

class RemedialTemplate extends Model
{
    use BelongsToOrganizationOrGlobal;

    protected $fillable = [
        'organization_id',
        'learning_objective_id',
        'error_rule_id',
        'difficulty_level',
        'template_json',
        'explanation_body',
        'is_approved',
    ];

    protected function casts(): array
    {
        return [
            'difficulty_level' => 'float',
            'template_json' => 'array',
            'is_approved' => 'boolean',
        ];
    }
}

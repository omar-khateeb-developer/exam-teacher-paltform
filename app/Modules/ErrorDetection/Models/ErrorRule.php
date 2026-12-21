<?php

namespace App\Modules\ErrorDetection\Models;

use App\Support\Tenancy\Concerns\BelongsToOrganizationOrGlobal;
use Illuminate\Database\Eloquent\Model;

class ErrorRule extends Model
{
    use BelongsToOrganizationOrGlobal;

    protected $fillable = [
        'organization_id',
        'code',
        'name',
        'description',
        'grammar_topic',
        'educational_level_id',
        'detection_logic_json',
        'positive_examples_json',
        'negative_examples_json',
        'explanation',
        'correct_form_template',
        'rule_version',
        'min_confidence',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'detection_logic_json' => 'array',
            'positive_examples_json' => 'array',
            'negative_examples_json' => 'array',
            'min_confidence' => 'float',
            'is_active' => 'boolean',
        ];
    }
}

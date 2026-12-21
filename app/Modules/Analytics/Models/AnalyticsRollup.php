<?php

namespace App\Modules\Analytics\Models;

use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class AnalyticsRollup extends Model
{
    use BelongsToOrganization;

    public $timestamps = false;

    protected $fillable = [
        'organization_id',
        'scope_type',
        'scope_id',
        'period_key',
        'metrics_json',
        'computed_at',
    ];

    protected function casts(): array
    {
        return [
            'metrics_json' => 'array',
            'computed_at' => 'datetime',
        ];
    }
}

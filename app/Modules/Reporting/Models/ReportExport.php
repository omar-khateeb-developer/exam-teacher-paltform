<?php

namespace App\Modules\Reporting\Models;

use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class ReportExport extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'requested_by_user_id',
        'report_type',
        'format',
        'filters_json',
        'status',
        'storage_path',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'filters_json' => 'array',
            'expires_at' => 'datetime',
        ];
    }
}

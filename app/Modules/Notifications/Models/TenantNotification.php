<?php

namespace App\Modules\Notifications\Models;

use Illuminate\Database\Eloquent\Model;

class TenantNotification extends Model
{
    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'notifications';

    protected $fillable = [
        'id',
        'organization_id',
        'user_id',
        'type',
        'data_json',
        'read_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'data_json' => 'array',
            'read_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}

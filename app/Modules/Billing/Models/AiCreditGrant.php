<?php

namespace App\Modules\Billing\Models;

use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class AiCreditGrant extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'source_type',
        'credits_granted',
        'credits_remaining',
        'expires_at',
    ];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }
}

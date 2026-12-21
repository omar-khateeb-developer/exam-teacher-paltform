<?php

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionPlan extends Model
{
    protected $fillable = [
        'code',
        'name_ar',
        'name_en',
        'billing_cycle',
        'trial_days',
        'grace_days',
        'storage_limit_mb',
        'included_ai_credits',
        'entitlements_json',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'entitlements_json' => 'array',
            'is_active' => 'boolean',
        ];
    }
}

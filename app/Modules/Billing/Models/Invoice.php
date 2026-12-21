<?php

namespace App\Modules\Billing\Models;

use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'subscription_id',
        'invoice_number',
        'currency',
        'subtotal_minor',
        'tax_rate_bp',
        'tax_minor',
        'total_minor',
        'payment_method_type',
        'status',
        'issued_at',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }
}

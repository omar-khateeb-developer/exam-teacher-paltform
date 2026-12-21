<?php

namespace App\Modules\Notifications\Services;

use App\Modules\Notifications\Models\TenantNotification;
use Illuminate\Support\Str;

class TenantNotificationService
{
    public function send(int $organizationId, int $userId, string $type, array $data): TenantNotification
    {
        return TenantNotification::query()->create([
            'id' => (string) Str::uuid(),
            'organization_id' => $organizationId,
            'user_id' => $userId,
            'type' => $type,
            'data_json' => $data,
            'created_at' => now(),
        ]);
    }
}

<?php

namespace App\Modules\Audit\Services;

use App\Modules\Audit\Models\AuditLog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    public function record(
        string $action,
        string $targetType,
        ?int $targetId = null,
        ?array $before = null,
        ?array $after = null,
        ?int $organizationId = null,
        ?int $actorUserId = null,
    ): AuditLog {
        $request = request();

        return AuditLog::query()->create([
            'organization_id' => $organizationId ?? app(TenantContext::class)->organizationId(),
            'actor_user_id' => $actorUserId ?? Auth::id(),
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'before_json' => $before,
            'after_json' => $after,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() ? mb_substr($request->userAgent(), 0, 255) : null,
            'created_at' => now(),
        ]);
    }
}

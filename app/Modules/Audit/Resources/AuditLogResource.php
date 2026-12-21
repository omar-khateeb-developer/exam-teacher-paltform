<?php

namespace App\Modules\Audit\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'actor_user_id' => $this->actor_user_id,
            'actor_name' => $this->whenLoaded('actor', fn () => $this->actor?->name),
            'action' => $this->action,
            'target_type' => $this->target_type,
            'target_id' => $this->target_id,
            'before' => $this->before_json,
            'after' => $this->after_json,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

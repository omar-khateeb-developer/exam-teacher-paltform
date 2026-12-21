<?php

namespace App\Modules\IdentityAuth\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'preferred_locale' => $this->preferred_locale,
            'preferred_theme' => $this->preferred_theme,
            'is_super_admin' => $this->is_super_admin,
            'status' => $this->status,
            'memberships' => $this->whenLoaded('organizationMemberships', fn () => $this->organizationMemberships->map(fn ($m) => [
                'id' => $m->id,
                'organization_id' => $m->organization_id,
                'organization_name' => $m->organization?->name,
                'organization_slug' => $m->organization?->slug,
                'branch_id' => $m->branch_id,
                'role_code' => $m->role?->code,
                'role_name_ar' => $m->role?->name_ar,
                'role_name_en' => $m->role?->name_en,
                'status' => $m->status,
            ])),
        ];
    }
}

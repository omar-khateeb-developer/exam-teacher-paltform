<?php

namespace App\Modules\Organizations\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrganizationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'type' => $this->type,
            'country_code' => $this->country_code,
            'default_locale' => $this->default_locale,
            'timezone' => $this->timezone,
            'status' => $this->status,
            'settings' => $this->settings_json ?? [],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

<?php

namespace App\Modules\Academics\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SchoolClassResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'branch_id' => $this->branch_id,
            'academic_year' => $this->academic_year,
            'name' => $this->name,
            'code' => $this->code,
            'status' => $this->status,
            'teachers' => $this->whenLoaded('teachers', fn () => $this->teachers->map(fn ($t) => [
                'id' => $t->id,
                'teacher_profile_id' => $t->teacher_profile_id,
                'is_primary' => $t->is_primary,
            ])),
            'enrollments_count' => $this->whenCounted('enrollments'),
        ];
    }
}

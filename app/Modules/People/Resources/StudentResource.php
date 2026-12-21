<?php

namespace App\Modules\People\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'global_student_code' => $this->global_student_code,
            'birth_year' => $this->birth_year,
            'is_minor' => $this->is_minor,
            'guardian_consent_status' => $this->guardian_consent_status,
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'phone' => $this->user->phone,
                'status' => $this->user->status,
            ]),
            'enrollments' => $this->whenLoaded('enrollments', fn () => $this->enrollments->map(fn ($e) => [
                'id' => $e->id,
                'class_id' => $e->class_id,
                'status' => $e->status,
                'enrolled_at' => $e->enrolled_at?->toIso8601String(),
            ])),
        ];
    }
}

<?php

namespace App\Modules\Academics\Models;

use App\Modules\People\Models\StudentProfile;
use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassEnrollment extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'class_id',
        'student_profile_id',
        'status',
        'enrolled_at',
        'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'enrolled_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function studentProfile(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class, 'student_profile_id');
    }
}

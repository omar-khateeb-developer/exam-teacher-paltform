<?php

namespace App\Modules\People\Models;

use App\Models\User;
use App\Modules\Academics\Models\ClassEnrollment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class StudentProfile extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'global_student_code',
        'birth_year',
        'is_minor',
        'guardian_consent_status',
    ];

    protected function casts(): array
    {
        return [
            'is_minor' => 'boolean',
            'birth_year' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(ClassEnrollment::class, 'student_profile_id');
    }

    public function parentLinks(): HasMany
    {
        return $this->hasMany(ParentStudentLink::class, 'student_profile_id');
    }
}

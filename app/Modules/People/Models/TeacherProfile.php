<?php

namespace App\Modules\People\Models;

use App\Models\User;
use App\Modules\Academics\Models\ClassTeacher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TeacherProfile extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'is_independent',
        'specialization',
        'bio',
    ];

    protected function casts(): array
    {
        return [
            'is_independent' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function classAssignments(): HasMany
    {
        return $this->hasMany(ClassTeacher::class, 'teacher_profile_id');
    }
}

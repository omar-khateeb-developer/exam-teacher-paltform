<?php

namespace App\Modules\Academics\Models;

use App\Modules\Organizations\Models\OrganizationBranch;
use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SchoolClass extends Model
{
    use BelongsToOrganization, SoftDeletes;

    protected $table = 'classes';

    protected $fillable = [
        'organization_id',
        'branch_id',
        'grade_id',
        'academic_year',
        'name',
        'code',
        'status',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(OrganizationBranch::class, 'branch_id');
    }

    public function teachers(): HasMany
    {
        return $this->hasMany(ClassTeacher::class, 'class_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(ClassEnrollment::class, 'class_id');
    }
}

<?php

namespace App\Modules\Subjects\Models;

use App\Support\Tenancy\Concerns\BelongsToOrganizationOrGlobal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Subject extends Model
{
    use BelongsToOrganizationOrGlobal, SoftDeletes;

    protected $fillable = ['organization_id', 'code', 'name_ar', 'name_en', 'default_content_language'];
}

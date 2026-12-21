<?php

namespace App\Modules\Memberships\Models;

use Illuminate\Database\Eloquent\Model;

class Permission extends Model
{
    protected $fillable = [
        'module',
        'code',
        'description',
    ];
}

<?php

namespace App\Modules\Taxonomy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EducationalLevel extends Model
{
    protected $fillable = ['code', 'name_ar', 'name_en', 'sort_order'];

    public function grades(): HasMany
    {
        return $this->hasMany(Grade::class, 'educational_level_id')->orderBy('sort_order');
    }
}

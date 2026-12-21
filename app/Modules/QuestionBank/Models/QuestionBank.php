<?php

namespace App\Modules\QuestionBank\Models;

use App\Modules\Subjects\Models\Subject;
use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class QuestionBank extends Model
{
    use BelongsToOrganization, SoftDeletes;

    protected $fillable = ['organization_id', 'owner_user_id', 'subject_id', 'title', 'visibility'];

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class, 'question_bank_id');
    }
}

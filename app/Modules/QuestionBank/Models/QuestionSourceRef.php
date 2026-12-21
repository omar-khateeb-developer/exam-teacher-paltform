<?php

namespace App\Modules\QuestionBank\Models;

use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class QuestionSourceRef extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'question_version_id',
        'source_id',
        'source_document_id',
        'page_number',
        'section_label',
        'excerpt',
        'learning_objective_id',
    ];
}

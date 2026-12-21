<?php

namespace App\Modules\Content\Models;

use App\Modules\LearningObjectives\Models\LearningObjective;
use App\Modules\Sources\Models\DocumentChunk;
use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ContentItem extends Model
{
    use BelongsToOrganization, SoftDeletes;

    protected $fillable = [
        'organization_id',
        'topic_id',
        'learning_objective_id',
        'item_type',
        'title',
        'body',
        'metadata_json',
        'source_chunk_id',
    ];

    protected function casts(): array
    {
        return [
            'metadata_json' => 'array',
        ];
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class, 'topic_id');
    }

    public function learningObjective(): BelongsTo
    {
        return $this->belongsTo(LearningObjective::class, 'learning_objective_id');
    }

    public function sourceChunk(): BelongsTo
    {
        return $this->belongsTo(DocumentChunk::class, 'source_chunk_id');
    }
}

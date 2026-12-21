<?php

namespace App\Modules\Sources\Models;

use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentChunk extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'source_document_id',
        'chunk_index',
        'page_number',
        'section_heading',
        'content_text',
        'token_estimate',
        'extracted_concepts_json',
        'teacher_verified',
    ];

    protected function casts(): array
    {
        return [
            'extracted_concepts_json' => 'array',
            'teacher_verified' => 'boolean',
        ];
    }

    public function sourceDocument(): BelongsTo
    {
        return $this->belongsTo(SourceDocument::class, 'source_document_id');
    }
}

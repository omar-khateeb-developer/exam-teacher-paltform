<?php

namespace App\Modules\Sources\Models;

use App\Support\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SourceDocument extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'source_id',
        'storage_disk',
        'storage_path',
        'original_filename',
        'mime_type',
        'file_size_bytes',
        'sha256_hash',
        'page_count',
    ];

    public function source(): BelongsTo
    {
        return $this->belongsTo(EducationalSource::class, 'source_id');
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(DocumentChunk::class, 'source_document_id')->orderBy('chunk_index');
    }
}

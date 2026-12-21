<?php

namespace App\Modules\Sources\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EducationalSourceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'owner_user_id' => $this->owner_user_id,
            'subject_id' => $this->subject_id,
            'educational_level_id' => $this->educational_level_id,
            'grade_id' => $this->grade_id,
            'topic_id' => $this->topic_id,
            'language' => $this->language,
            'source_type' => $this->source_type,
            'title' => $this->title,
            'external_url' => $this->external_url,
            'processing_status' => $this->processing_status,
            'processing_error' => $this->processing_error,
            'documents' => $this->whenLoaded('documents', fn () => $this->documents->map(fn ($doc) => [
                'id' => $doc->id,
                'original_filename' => $doc->original_filename,
                'mime_type' => $doc->mime_type,
                'file_size_bytes' => $doc->file_size_bytes,
                'sha256_hash' => $doc->sha256_hash,
                'page_count' => $doc->page_count,
                'chunks' => $doc->relationLoaded('chunks') ? $doc->chunks->map(fn ($c) => [
                    'id' => $c->id,
                    'chunk_index' => $c->chunk_index,
                    'page_number' => $c->page_number,
                    'section_heading' => $c->section_heading,
                    'content_text' => $c->content_text,
                    'token_estimate' => $c->token_estimate,
                    'extracted_concepts' => $c->extracted_concepts_json,
                    'teacher_verified' => $c->teacher_verified,
                ]) : [],
            ])),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

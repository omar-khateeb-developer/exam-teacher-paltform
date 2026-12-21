<?php

namespace App\Modules\Sources\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Content\Models\Topic;
use App\Modules\DocumentProcessing\Jobs\ProcessEducationalSourceJob;
use App\Modules\Sources\Models\DocumentChunk;
use App\Modules\Sources\Models\EducationalSource;
use App\Modules\Sources\Models\SourceDocument;
use App\Modules\Sources\Resources\EducationalSourceResource;
use App\Modules\Subjects\Models\Subject;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantPaths;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SourceController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', EducationalSource::class);

        $sources = EducationalSource::query()->latest('id')->paginate(25);

        return response()->json([
            'data' => EducationalSourceResource::collection($sources->items()),
            'meta' => ['total' => $sources->total(), 'current_page' => $sources->currentPage()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', EducationalSource::class);
        $orgId = $this->tenantContext->requireOrganizationId();

        $validated = $request->validate([
            'subject_id' => ['required', 'integer'],
            'educational_level_id' => ['nullable', 'integer', 'exists:educational_levels,id'],
            'grade_id' => ['nullable', 'integer', 'exists:grades,id'],
            'topic_id' => ['nullable', 'integer'],
            'language' => ['sometimes', 'in:ar,en'],
            'source_type' => ['required', 'in:pdf,docx,txt,manual,url'],
            'title' => ['required', 'string', 'max:255'],
            'file' => ['required_if:source_type,pdf,docx,txt', 'file', 'max:20480'],
            'raw_text' => ['required_if:source_type,manual', 'nullable', 'string'],
            'external_url' => ['required_if:source_type,url', 'nullable', 'url:http,https', 'max:500'],
        ]);

        Subject::query()->findOrFail($validated['subject_id']);
        if (! empty($validated['topic_id'])) {
            Topic::query()->findOrFail($validated['topic_id']);
        }

        if ($request->hasFile('file')) {
            $ext = strtolower($request->file('file')->getClientOriginalExtension());
            if ($ext !== $validated['source_type']) {
                throw ValidationException::withMessages(['file' => [__('Uploaded file extension does not match source_type.')]]);
            }
        }

        $source = EducationalSource::query()->create([
            'organization_id' => $orgId,
            'owner_user_id' => $request->user()->id,
            'subject_id' => $validated['subject_id'],
            'educational_level_id' => $validated['educational_level_id'] ?? null,
            'grade_id' => $validated['grade_id'] ?? null,
            'topic_id' => $validated['topic_id'] ?? null,
            'language' => $validated['language'] ?? 'en',
            'source_type' => $validated['source_type'],
            'title' => $validated['title'],
            'external_url' => $validated['external_url'] ?? null,
            'raw_text' => $validated['raw_text'] ?? null,
            'processing_status' => 'pending',
        ]);

        $documentId = null;
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $hash = hash_file('sha256', $file->getRealPath());
            $dir = TenantPaths::storageDirectory($orgId, 'sources');
            $storedPath = $file->storeAs($dir, "{$source->id}_{$hash}.{$validated['source_type']}", 'local');

            $document = SourceDocument::query()->create([
                'organization_id' => $orgId,
                'source_id' => $source->id,
                'storage_disk' => 'local',
                'storage_path' => $storedPath,
                'original_filename' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'file_size_bytes' => $file->getSize(),
                'sha256_hash' => $hash,
            ]);
            $documentId = $document->id;
        }

        $this->auditLogger->record('source.created', 'educational_source', $source->id, null, [
            'source_type' => $source->source_type,
            'title' => $source->title,
        ]);

        ProcessEducationalSourceJob::dispatch($source->id, $documentId, $orgId);

        $source->refresh()->load('documents.chunks');

        return response()->json(['data' => new EducationalSourceResource($source)], 201);
    }

    public function show(int $sourceId): JsonResponse
    {
        $source = EducationalSource::query()->with('documents.chunks')->findOrFail($sourceId);
        Gate::authorize('view', $source);

        return response()->json(['data' => new EducationalSourceResource($source)]);
    }

    public function reprocess(int $sourceId): JsonResponse
    {
        $source = EducationalSource::query()->findOrFail($sourceId);
        Gate::authorize('update', $source);

        $latestDocId = $source->documents()->latest('id')->value('id');
        ProcessEducationalSourceJob::dispatch($source->id, $latestDocId, $source->organization_id);

        return response()->json(['data' => new EducationalSourceResource($source->fresh('documents.chunks'))]);
    }

    public function reviewChunk(Request $request, int $sourceId, int $chunkId): JsonResponse
    {
        $source = EducationalSource::query()->findOrFail($sourceId);
        Gate::authorize('update', $source);

        $chunk = DocumentChunk::query()
            ->whereHas('sourceDocument', fn ($q) => $q->where('source_id', $source->id))
            ->findOrFail($chunkId);

        $validated = $request->validate([
            'section_heading' => ['nullable', 'string', 'max:255'],
            'content_text' => ['sometimes', 'string'],
            'extracted_concepts' => ['sometimes', 'array'],
            'teacher_verified' => ['sometimes', 'boolean'],
        ]);

        $chunk->update([
            'section_heading' => array_key_exists('section_heading', $validated) ? $validated['section_heading'] : $chunk->section_heading,
            'content_text' => $validated['content_text'] ?? $chunk->content_text,
            'extracted_concepts_json' => $validated['extracted_concepts'] ?? $chunk->extracted_concepts_json,
            'teacher_verified' => $validated['teacher_verified'] ?? true,
        ]);

        $source->update(['processing_status' => 'reviewed']);

        return response()->json(['data' => [
            'id' => $chunk->id,
            'teacher_verified' => $chunk->teacher_verified,
            'source_status' => $source->processing_status,
        ]]);
    }

    public function destroy(int $sourceId): JsonResponse
    {
        $source = EducationalSource::query()->findOrFail($sourceId);
        Gate::authorize('delete', $source);

        foreach ($source->documents as $doc) {
            Storage::disk($doc->storage_disk)->delete($doc->storage_path);
        }

        $source->delete();
        $this->auditLogger->record('source.deleted', 'educational_source', $source->id);

        return response()->json(['data' => ['deleted' => true]]);
    }
}

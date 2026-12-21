<?php

namespace App\Modules\DocumentProcessing\Services;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\DocumentProcessing\Contracts\TextExtractorInterface;
use App\Modules\DocumentProcessing\Extractors\DocxExtractor;
use App\Modules\DocumentProcessing\Extractors\PdfExtractor;
use App\Modules\DocumentProcessing\Extractors\TxtExtractor;
use App\Modules\DocumentProcessing\Extractors\UrlExtractor;
use App\Modules\Sources\Models\DocumentChunk;
use App\Modules\Sources\Models\EducationalSource;
use App\Modules\Sources\Models\SourceDocument;
use App\Support\Tenancy\TenantPaths;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class SourceProcessingService
{
    /** @var array<int, TextExtractorInterface> */
    private array $extractors;

    public function __construct(
        private readonly DocumentChunker $chunker,
        private readonly LocalConceptExtractor $conceptExtractor,
        private readonly AuditLogger $auditLogger,
        TxtExtractor $txtExtractor,
        DocxExtractor $docxExtractor,
        PdfExtractor $pdfExtractor,
        UrlExtractor $urlExtractor,
    ) {
        $this->extractors = [$txtExtractor, $docxExtractor, $pdfExtractor, $urlExtractor];
    }

    public function process(EducationalSource $source, ?SourceDocument $document = null): ?SourceDocument
    {
        $source->update(['processing_status' => 'processing', 'processing_error' => null]);

        try {
            $extractor = $this->resolveExtractor($source->source_type);

            if ($source->source_type === 'manual') {
                return $this->processManualOrUrl($source, (string) $source->raw_text, 'manual.txt', 'text/plain', $extractor, false);
            }

            if ($source->source_type === 'url') {
                $extracted = $extractor->extract((string) $source->external_url, false);
                $serialized = collect($extracted->pages)->flatMap(fn ($p) => $p->sections)->pluck('text')->implode("\n\n");

                return $this->persistExtracted($source, $extracted, hash('sha256', (string) $source->external_url.'|'.$serialized), null, $serialized, 'text/html');
            }

            if (! $document) {
                $document = $source->documents()->latest('id')->firstOrFail();
            }

            // Incremental processing: skip if this exact document hash was already chunked and source is completed/reviewed
            $alreadyProcessed = $document->chunks()->exists()
                && SourceDocument::query()
                    ->where('source_id', $source->id)
                    ->where('sha256_hash', $document->sha256_hash)
                    ->where('id', '!=', $document->id)
                    ->whereHas('chunks')
                    ->exists();

            if ($alreadyProcessed) {
                $source->update(['processing_status' => 'completed']);

                return $document;
            }

            $absolutePath = Storage::disk($document->storage_disk)->path($document->storage_path);
            $extracted = $extractor->extract($absolutePath, true);

            return $this->storeChunksForDocument($source, $document, $extracted);
        } catch (Throwable $e) {
            $source->update([
                'processing_status' => 'failed',
                'processing_error' => mb_substr($e->getMessage(), 0, 1000),
            ]);

            throw $e;
        }
    }

    private function processManualOrUrl(
        EducationalSource $source,
        string $content,
        string $filename,
        string $mime,
        TextExtractorInterface $extractor,
        bool $isFilePath,
    ): SourceDocument {
        $hash = hash('sha256', $content);

        $unchanged = $source->documents()
            ->where('sha256_hash', $hash)
            ->whereHas('chunks')
            ->first();

        if ($unchanged) {
            $source->update(['processing_status' => 'completed']);

            return $unchanged;
        }

        $extracted = $extractor->extract($content, $isFilePath);

        return $this->persistExtracted($source, $extracted, $hash, $filename, $content, $mime);
    }

    private function persistExtracted(
        EducationalSource $source,
        \App\Modules\DocumentProcessing\Dto\ExtractedDocument $extracted,
        string $hash,
        ?string $filename,
        string $rawPayload,
        string $mime,
    ): SourceDocument {
        $unchanged = $source->documents()
            ->where('sha256_hash', $hash)
            ->whereHas('chunks')
            ->first();

        if ($unchanged) {
            $source->update(['processing_status' => 'completed']);

            return $unchanged;
        }

        $dir = TenantPaths::storageDirectory($source->organization_id, 'sources');
        $path = "{$dir}/{$source->id}_{$hash}.txt";
        Storage::disk('local')->put($path, $rawPayload);

        $document = SourceDocument::query()->create([
            'organization_id' => $source->organization_id,
            'source_id' => $source->id,
            'storage_disk' => 'local',
            'storage_path' => $path,
            'original_filename' => $filename,
            'mime_type' => $mime,
            'file_size_bytes' => strlen($rawPayload),
            'sha256_hash' => $hash,
            'page_count' => $extracted->pageCount,
        ]);

        return $this->storeChunksForDocument($source, $document, $extracted);
    }

    private function storeChunksForDocument(
        EducationalSource $source,
        SourceDocument $document,
        \App\Modules\DocumentProcessing\Dto\ExtractedDocument $extracted,
    ): SourceDocument {
        $chunks = $this->chunker->chunk($extracted);

        DB::transaction(function () use ($source, $document, $extracted, $chunks) {
            $document->update(['page_count' => $extracted->pageCount]);
            $document->chunks()->delete();

            foreach ($chunks as $chunk) {
                $concepts = $this->conceptExtractor->extract($chunk['content_text'], $chunk['section_heading']);

                DocumentChunk::query()->create([
                    'organization_id' => $source->organization_id,
                    'source_document_id' => $document->id,
                    'chunk_index' => $chunk['chunk_index'],
                    'page_number' => $chunk['page_number'],
                    'section_heading' => $chunk['section_heading'],
                    'content_text' => $chunk['content_text'],
                    'token_estimate' => $chunk['token_estimate'],
                    'extracted_concepts_json' => $concepts,
                    'teacher_verified' => false,
                ]);
            }

            $source->update(['processing_status' => 'completed', 'processing_error' => null]);

            $this->auditLogger->record(
                'source.processed',
                'educational_source',
                $source->id,
                null,
                ['source_document_id' => $document->id, 'chunk_count' => count($chunks)],
                $source->organization_id,
                $source->owner_user_id,
            );
        });

        return $document->load('chunks');
    }

    private function resolveExtractor(string $sourceType): TextExtractorInterface
    {
        foreach ($this->extractors as $extractor) {
            if ($extractor->supports($sourceType)) {
                return $extractor;
            }
        }

        throw new RuntimeException("Unsupported source type: {$sourceType}");
    }
}

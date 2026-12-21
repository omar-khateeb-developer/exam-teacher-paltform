<?php

namespace App\Modules\DocumentProcessing\Jobs;

use App\Modules\DocumentProcessing\Services\SourceProcessingService;
use App\Modules\Sources\Models\EducationalSource;
use App\Modules\Sources\Models\SourceDocument;
use App\Support\Tenancy\Jobs\TenantAwareJob;

class ProcessEducationalSourceJob extends TenantAwareJob
{
    public function __construct(
        public readonly int $sourceId,
        public readonly ?int $documentId = null,
        ?int $organizationId = null,
    ) {
        parent::__construct($organizationId);
    }

    protected function handleInTenant(): void
    {
        $source = EducationalSource::query()->findOrFail($this->sourceId);
        $document = $this->documentId
            ? SourceDocument::query()->find($this->documentId)
            : null;

        app(SourceProcessingService::class)->process($source, $document);
    }
}

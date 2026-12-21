<?php

namespace App\Modules\DocumentProcessing\Contracts;

use App\Modules\DocumentProcessing\Dto\ExtractedDocument;

interface TextExtractorInterface
{
    public function supports(string $sourceType): bool;

    public function extract(string $input, bool $isFilePath = true): ExtractedDocument;
}

<?php

namespace App\Modules\DocumentProcessing\Dto;

class ExtractedDocument
{
    /**
     * @param  array<int, ExtractedPage>  $pages
     */
    public function __construct(
        public readonly array $pages,
        public readonly int $pageCount,
    ) {}
}
